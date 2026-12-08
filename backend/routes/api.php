<?php

use App\Http\Controllers\AnalyticsCollectController;
use App\Http\Controllers\AnalyticsReportController;
use App\Http\Controllers\SiteHealthController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\MailSetupController;
use App\Http\Controllers\MessageListController;
use App\Http\Controllers\MessageDetailController;
use App\Http\Controllers\MessageActionController;
use App\Http\Controllers\OutboundMailController;
use App\Http\Controllers\WebsiteContactController;
use App\Http\Controllers\MailProtectionController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// No mailbox, account, or message data is included in this anonymous endpoint.
Route::get('/status', function (): JsonResponse {
    try {
        DB::select('SELECT 1');
        return response()->json(['service' => 'cross-domain-email-api', 'status' => 'ready', 'database' => 'connected']);
    } catch (Throwable $exception) {
        report($exception);
        return response()->json(['service' => 'cross-domain-email-api', 'status' => 'unavailable', 'database' => 'unavailable'], 503);
    }
});

// Machine-only authenticated bridge for the corporate website's saved enquiries.
// Payload HMAC is verified before validation or database access; not a public form.
Route::post('/internal/website-contact', [WebsiteContactController::class, 'store'])
    ->middleware('throttle:30,1');

// Public, cookie-less visit beacon for the owner's own sites (config/analytics.php).
// Origin-checked and rate limited per visitor inside the controller, because
// REMOTE_ADDR is the shared gateway here. Always answers 204.
Route::post('/collect', [AnalyticsCollectController::class, 'store']);

// All mailbox data is restricted to the authenticated administrator session.
// The web middleware group applies cookies, database sessions and CSRF checks.
Route::middleware('web')->group(function (): void {
    Route::get('/auth/csrf', [AuthController::class, 'csrf']);
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth:web')->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/domains', [MailSetupController::class, 'domains']);
        Route::post('/domains', [MailSetupController::class, 'addDomain'])->middleware('throttle:20,1');
        Route::get('/mailboxes', [MailSetupController::class, 'mailboxes']);
        Route::post('/mailboxes', [MailSetupController::class, 'addMailbox'])->middleware('throttle:20,1');
        Route::get('/mail-protection', [MailProtectionController::class, 'index']);
        Route::post('/mail-protection/aliases', [MailProtectionController::class, 'addAlias'])->middleware('throttle:20,1');
        Route::delete('/mail-protection/aliases/{id}', [MailProtectionController::class, 'removeAlias'])->whereNumber('id');
        Route::post('/mail-protection/rules', [MailProtectionController::class, 'addRule'])->middleware('throttle:30,1');
        Route::delete('/mail-protection/rules/{id}', [MailProtectionController::class, 'removeRule'])->whereNumber('id');
        Route::get('/analytics/summary', [AnalyticsReportController::class, 'summary']);
        Route::get('/analytics/visits', [AnalyticsReportController::class, 'visits']);
        Route::get('/analytics/owner-links', [AnalyticsReportController::class, 'ownerLinks']);
        Route::get('/site-health', [SiteHealthController::class, 'index']);
        Route::get('/analytics/visits/{publicId}', [AnalyticsReportController::class, 'show'])->whereUuid('publicId');
        Route::get('/outbound/status', [OutboundMailController::class, 'status']);
        Route::post('/drafts', [OutboundMailController::class, 'createDraft'])->middleware('throttle:60,1');
        Route::patch('/drafts/{id}', [OutboundMailController::class, 'updateDraft'])->whereNumber('id')->middleware('throttle:60,1');
        Route::delete('/drafts/{id}', [OutboundMailController::class, 'deleteDraft'])->whereNumber('id');
        Route::post('/drafts/{id}/attachments', [OutboundMailController::class, 'uploadAttachment'])->whereNumber('id')->middleware('throttle:30,1');
        Route::delete('/drafts/{id}/attachments/{attachmentId}', [OutboundMailController::class, 'deleteAttachment'])->whereNumber('id')->whereNumber('attachmentId');
        Route::post('/drafts/{id}/send', [OutboundMailController::class, 'sendDraft'])->whereNumber('id')->middleware('throttle:10,1');
        Route::get('/messages/unread-count', [MessageListController::class, 'unreadCount']);
        Route::post('/messages/actions', [MessageActionController::class, 'bulk'])->middleware('throttle:60,1');
        Route::get('/messages', [MessageListController::class, 'index']);
        Route::get('/messages/{id}', [MessageDetailController::class, 'show'])->whereNumber('id');
        Route::get('/messages/{id}/attachments/{index}', [MessageDetailController::class, 'attachment'])->whereNumber('id')->whereNumber('index')->middleware('throttle:60,1');
        Route::patch('/messages/{id}/read', [MessageDetailController::class, 'markRead'])->whereNumber('id');
    });
});
