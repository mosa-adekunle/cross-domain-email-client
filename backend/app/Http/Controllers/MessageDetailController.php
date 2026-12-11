<?php

namespace App\Http\Controllers;

use App\Support\ArchivedMimeAttachments;
use App\Support\ArchivedHtmlPreview;
use App\Support\EmailTextPreview;
use App\Support\OutboundMessageData;
use App\Support\SenderIdentity;
use Aws\S3\S3Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use ZBateson\MailMimeParser\Message;

class MessageDetailController
{
    public function show(int $id): JsonResponse
    {
        $message = DB::table('mail_messages as m')
            ->join('mailboxes as b', 'b.id', '=', 'm.mailbox_id')
            ->leftJoin('incoming_objects as o', 'o.id', '=', 'm.incoming_object_id')
            ->where('m.id', $id)
            ->whereNull('m.deleted_at')
            ->select(
                'm.id', 'm.mailbox_id', 'b.address as mailbox_address', 'm.folder',
                'm.from_address', 'm.from_name', 'm.subject', 'm.preview_text',
                'm.received_at', 'm.sent_at', 'm.created_at', 'm.is_read', 'm.is_spam', 'm.headers_metadata',
                'm.draft_body_text', 'm.draft_body_html', 'm.incoming_object_id',
                'm.internet_message_id', 'm.in_reply_to', 'm.delivery_status', 'm.direction',
                'o.r2_bucket', 'o.r2_object_key', 'o.size_bytes'
            )->first();

        if (! $message) {
            abort(404, 'Message not found.');
        }

        $recipients = DB::table('mail_recipients')
            ->where('mail_message_id', $id)->orderBy('id')
            ->get(['type', 'address']);
        $to = $recipients->where('type', 'to')->pluck('address')->implode(', ');
        $cc = $recipients->where('type', 'cc')->pluck('address')->implode(', ');
        $bcc = $recipients->where('type', 'bcc')->pluck('address')->implode(', ');
        $from = trim((string) ($message->from_name ?? '')) ?: (string) ($message->from_address ?? '');
        $body = (string) ($message->draft_body_text ?? '');
        $bodyHtml = (string) ($message->draft_body_html ?? '');
        $attachments = [];

        if ($message->incoming_object_id !== null) {
            try {
                $raw = $this->readArchive($message);
                $parsed = Message::from($raw, false);
                $attachments = ArchivedMimeAttachments::listing($parsed);
                $bodyHtml = (string) ($parsed->getHtmlContent() ?? '');
                $body = (string) ($parsed->getTextContent() ?? '');
                if (trim($body) === '' || EmailTextPreview::safeStored($body) === '') {
                    $body = $this->htmlToText((string) ($parsed->getHtmlContent() ?? ''));
                }
                $sender = SenderIdentity::fromMessage($parsed, (string) ($message->from_address ?? ''));
                $from = $sender['name'] && $sender['email']
                    ? $sender['name'].' <'.$sender['email'].'>'
                    : ($sender['email'] ?: $from);
                $to = (string) ($parsed->getHeaderValue('To') ?: $to);
                $cc = (string) ($parsed->getHeaderValue('Cc') ?: $cc);
            } catch (Throwable $error) {
                report($error);
                return response()->json(['message' => 'Unable to retrieve the archived email. Please try again.'], 502)
                    ->header('Cache-Control', 'no-store');
            }
        } else {
            $attachments = DB::table('outbound_attachment_blobs')->where('mail_message_id', $id)
                ->orderBy('id')->get(['id', 'filename', 'content_type', 'size_bytes'])
                ->map(fn ($file) => [
                    'index' => $file->id, 'filename' => $file->filename,
                    'content_type' => $file->content_type, 'size_bytes' => $file->size_bytes,
                    'is_inline' => false, 'content_id' => null,
                    'can_preview' => in_array($file->content_type, ['image/png','image/jpeg','image/gif','image/webp','application/pdf','text/plain'], true),
                ])->all();
            if ($body === '') $body = $this->htmlToText($bodyHtml);
        }

        // Bound both versions; render HTML only in an isolated sandbox on the client.
        // Never return an unbounded sender-controlled HTML payload.
        $htmlTruncated = mb_strlen($bodyHtml, 'UTF-8') > 500000;
        if ($htmlTruncated) $bodyHtml = '';
        $truncated = mb_strlen($body, 'UTF-8') > 500000;
        if ($truncated) {
            $body = mb_substr($body, 0, 500000, 'UTF-8');
        }

        return response()->json([
            'message' => [
                'id' => $message->id,
                'subject' => $message->subject,
                'from' => $from,
                'to' => $to,
                'cc' => $cc,
                'bcc' => $bcc,
                'to_addresses' => $recipients->where('type', 'to')->pluck('address')->values()->all(),
                'cc_addresses' => $recipients->where('type', 'cc')->pluck('address')->values()->all(),
                'bcc_addresses' => $recipients->where('type', 'bcc')->pluck('address')->values()->all(),
                'from_address' => $message->from_address,
                'mailbox_id' => $message->mailbox_id ?? null,
                'direction' => $message->direction,
                'delivery_status' => $message->delivery_status,
                // Normalized IDs preserve reply threading even when the MIME parser
                // originally stored an unbracketed Message-ID. For malformed
                // legacy IDs, omit the header rather than blocking a reply.
                'internet_message_id' => OutboundMessageData::singleMessageId((string) ($message->internet_message_id ?? '')),
                'in_reply_to' => $message->in_reply_to,
                'mailbox_address' => $message->mailbox_address,
                'folder' => $message->folder,
                'received_at' => $message->received_at,
                'sent_at' => $message->sent_at,
                'created_at' => $message->created_at,
                'is_read' => (bool) $message->is_read,
                'is_spam' => (bool) $message->is_spam,
                'spam_assessment' => json_decode((string) ($message->headers_metadata ?? '{}'), true) ?: [],
                'body' => $body,
                'body_html' => $bodyHtml,
                'body_truncated' => $truncated,
                'html_truncated' => $htmlTruncated,
                'attachments' => $attachments,
            ],
        ])->header('Cache-Control', 'no-store');
    }



    /**
     * This is a document navigation, NOT a JSON API. The separate HTTP response
     * gives the isolated iframe an email-specific CSP; srcdoc would inherit and
     * therefore be blocked by the main application's restrictive style-src.
     */
    public function htmlPreview(int $id): SymfonyResponse
    {
        $this->requireAdminForPreview();

        $item = DB::table('mail_messages as m')
            ->leftJoin('incoming_objects as o', 'o.id', '=', 'm.incoming_object_id')
            ->where('m.id', $id)->whereNull('m.deleted_at')
            ->select('m.id', 'm.incoming_object_id', 'm.draft_body_html',
                'o.r2_bucket', 'o.r2_object_key', 'o.size_bytes')
            ->first();
        if (! $item) abort(404, 'Message not found.');

        $html = (string) ($item->draft_body_html ?? '');
        $cidImages = [];
        try {
            if ($item->incoming_object_id !== null) {
                $parsed = Message::from($this->readArchive($item), false);
                $html = (string) ($parsed->getHtmlContent() ?? '');
                $total = 0;
                $embeddedImages = 0;
                foreach (ArchivedMimeAttachments::parts($parsed) as $part) {
                    $mime = strtolower(trim((string) $part->getContentType()));
                    $mime = match ($mime) {
                        'image/jpg', 'image/pjpeg' => 'image/jpeg',
                        'image/x-png' => 'image/png',
                        default => $mime,
                    };
                    $references = array_filter([
                        (string) ($part->getContentId() ?: $part->getHeaderValue('Content-ID') ?: ''),
                        (string) ($part->getHeaderValue('Content-Location') ?: ''),
                        (string) ($part->getFilename() ?? ''),
                    ], fn (string $value) => trim($value) !== '');
                    if (! $references || ! in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) continue;
                    if ($embeddedImages >= 12 || $total >= 4 * 1024 * 1024) break;
                    $reported = $part->getBinaryContentStream()?->getSize();
                    if ($reported !== null && $reported > 1024 * 1024) continue;
                    $bytes = ArchivedMimeAttachments::decodedBytes($part);
                    if (strlen($bytes) > 1024 * 1024 ||
                        ArchivedMimeAttachments::previewMime($mime, $bytes) !== $mime) continue;
                    $total += strlen($bytes);
                    if ($total > 4 * 1024 * 1024) break;
                    $embeddedImages++;
                    $data = 'data:'.$mime.';base64,'.base64_encode($bytes);
                    foreach ($references as $reference) {
                        $key = ArchivedHtmlPreview::imageReferenceKey($reference);
                        if ($key !== '') $cidImages[$key] ??= $data;
                        $path = parse_url($reference, PHP_URL_PATH);
                        $basename = is_string($path) ? basename($path) : '';
                        if ($basename !== '' && $basename !== '.') {
                            $cidImages[ArchivedHtmlPreview::imageReferenceKey($basename)] ??= $data;
                        }
                    }
                }
            }
        } catch (Throwable $error) {
            report($error);
            abort(502, 'Unable to retrieve the archived email.');
        }

        if ($html === '' || mb_strlen($html, 'UTF-8') > 500000) {
            abort(404, 'HTML version is not available.');
        }

        $showImages = request()->query('images') === '1';
        $imageSources = $showImages ? 'data: https:' : 'data:';
        $fontSources = $showImages ? 'https: data:' : "'none'";
        $scriptHash = base64_encode(hash('sha256', ArchivedHtmlPreview::resizeScript(), true));
        // Only the trusted height-reporting script may run. Sender scripts were
        // already stripped. The iframe remains on an opaque sandbox origin.
        $csp = "default-src 'none'; script-src 'sha256-{$scriptHash}'; style-src 'unsafe-inline'; ".
            "img-src {$imageSources}; font-src {$fontSources}; connect-src 'none'; ".
            "object-src 'none'; frame-src 'none'; form-action 'none'; ".
            "base-uri 'none'; frame-ancestors 'self'; ".
            "sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox";

        return response(ArchivedHtmlPreview::render($html, $cidImages, $showImages), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => $csp,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function requireAdminForPreview(): void
    {
        $user = request()->user('web');
        abort_unless($user && $user->is_admin && $user->is_active, 403, 'Administrator access required.');
    }

    public function attachment(int $id, int $index): SymfonyResponse
    {
        // Route is under auth:web, and deleted / unknown messages are 404.
        // Never accept an R2 object key, filename or bucket from the browser.
        if ($index < 0) abort(404, 'Attachment not found.');

        // Sent messages and drafts store their own attachment bytes in PostgreSQL.
        // The client uses their database ID as the attachment index.
        $outgoing = DB::table('mail_messages')->where('id', $id)->whereNull('deleted_at')
            ->whereNull('incoming_object_id')->first(['id']);
        if ($outgoing) {
            $file = DB::selectOne(
                "SELECT filename, content_type, encode(content, 'base64') AS encoded_content FROM outbound_attachment_blobs WHERE mail_message_id = ? AND id = ?",
                [$id, $index]
            );
            if (! $file) abort(404, 'Attachment not found.');
            $bytes = base64_decode((string) $file->encoded_content, true);
            if ($bytes === false) abort(502, 'Unable to read attachment.');
            $isPreview = request()->query('preview') === '1';
            $safeMime = ArchivedMimeAttachments::previewMime((string) $file->content_type, $bytes);
            if ($isPreview && $safeMime === null) {
                return response()->json(['message' => 'This file cannot be previewed safely. Use Download instead.'], 415)
                    ->header('Cache-Control', 'no-store');
            }
            $name = ArchivedMimeAttachments::filename((string) $file->filename, 0);
            $disposition = HeaderUtils::makeDisposition(
                $isPreview ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                $name, ArchivedMimeAttachments::asciiFilename($name)
            );
            return response($bytes, 200, [
                'Content-Type' => $isPreview ? $safeMime : 'application/octet-stream',
                'Content-Disposition' => $disposition,
                'Content-Length' => (string) strlen($bytes),
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
                'Cross-Origin-Resource-Policy' => 'same-origin',
                'Referrer-Policy' => 'no-referrer',
                'Content-Security-Policy' => "sandbox; default-src 'none'",
            ]);
        }
        if ($index >= ArchivedMimeAttachments::MAX_ATTACHMENTS) abort(404, 'Attachment not found.');

        $item = DB::table('mail_messages as m')
            ->join('incoming_objects as o', 'o.id', '=', 'm.incoming_object_id')
            ->where('m.id', $id)
            ->whereNull('m.deleted_at')
            ->select('o.r2_bucket', 'o.r2_object_key', 'o.size_bytes')
            ->first();

        if (! $item) abort(404, 'Attachment not found.');

        try {
            $parsed = Message::from($this->readArchive($item), false);
            $part = ArchivedMimeAttachments::parts($parsed)[$index] ?? null;
            if ($part === null) abort(404, 'Attachment not found.');

            $bytes = ArchivedMimeAttachments::decodedBytes($part);
            $name = ArchivedMimeAttachments::filename((string) ($part->getFilename() ?? ''), $index);
            $isPreview = request()->query('preview') === '1';
            $safeMime = ArchivedMimeAttachments::previewMime((string) $part->getContentType(), $bytes);

            if ($isPreview && $safeMime === null) {
                return response()->json(['message' => 'This file type cannot be previewed safely. Use Download instead.'], 415)
                    ->header('Cache-Control', 'no-store');
            }

            $disposition = HeaderUtils::makeDisposition(
                $isPreview ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                $name,
                ArchivedMimeAttachments::asciiFilename($name)
            );

            return response($bytes, 200, [
                'Content-Type' => $isPreview ? $safeMime : 'application/octet-stream',
                'Content-Disposition' => $disposition,
                'Content-Length' => (string) strlen($bytes),
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
                'Cross-Origin-Resource-Policy' => 'same-origin',
                'Referrer-Policy' => 'no-referrer',
                'Content-Security-Policy' => "sandbox; default-src 'none'",
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            throw $error;
        } catch (Throwable $error) {
            report($error);
            return response()->json(['message' => 'The attachment could not be retrieved. Please try again.'], 502)
                ->header('Cache-Control', 'no-store');
        }
    }

    public function markRead(int $id): JsonResponse
    {
        $updated = DB::table('mail_messages')
            ->where('id', $id)->whereNull('deleted_at')
            ->update(['is_read' => true, 'updated_at' => now()]);
        if ($updated === 0 && ! DB::table('mail_messages')->where('id', $id)->whereNull('deleted_at')->exists()) {
            abort(404, 'Message not found.');
        }
        return response()->json(['message' => 'Marked as read.'])->header('Cache-Control', 'no-store');
    }

    private function readArchive(object $item): string
    {
        $account = (string) config('mailarchive.account_id');
        $key = (string) config('mailarchive.access_key_id');
        $secret = (string) config('mailarchive.secret_access_key');
        $bucket = (string) config('mailarchive.bucket');
        $max = (int) config('mailarchive.max_bytes');

        if ($account === '' || $key === '' || $secret === '' || $bucket === '' ||
            $bucket !== $item->r2_bucket || ! $item->r2_object_key ||
            ($item->size_bytes !== null && $item->size_bytes > $max)) {
            throw new \RuntimeException('Archived email is not available.');
        }

        $s3 = new S3Client([
            'version' => 'latest',
            'region' => 'auto',
            'endpoint' => 'https://'.$account.'.r2.cloudflarestorage.com',
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => $key, 'secret' => $secret],
            'http' => ['timeout' => 45, 'connect_timeout' => 10],
        ]);
        $object = $s3->getObject(['Bucket' => $bucket, 'Key' => $item->r2_object_key]);
        $raw = (string) $object['Body'];
        if (strlen($raw) > $max) {
            throw new \RuntimeException('Archived email exceeds configured size limit.');
        }
        return $raw;
    }

    private function htmlToText(string $html): string
    {
        // Never execute email HTML in the browser or load remote resources.
        return EmailTextPreview::fromHtml($html);
    }
}
