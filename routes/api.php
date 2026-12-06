<?php

use App\Http\Controllers\Api\V1\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Api\V1\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Api\V1\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Api\V1\Admin\BannerController as AdminBannerController;
use App\Http\Controllers\Api\V1\Admin\BulkImportController as AdminBulkImportController;
use App\Http\Controllers\Api\V1\Admin\BunnyController as AdminBunnyController;
use App\Http\Controllers\Api\V1\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\V1\Admin\CommentModerationController as AdminCommentModerationController;
use App\Http\Controllers\Api\V1\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\EpisodeController as AdminEpisodeController;
use App\Http\Controllers\Api\V1\Admin\EpisodeSubtitleController as AdminEpisodeSubtitleController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\SeriesController as AdminSeriesController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionPlanController as AdminSubscriptionPlanController;
use App\Http\Controllers\Api\V1\Admin\TagController as AdminTagController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\Admin\VideoUploadController as AdminVideoUploadController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\InteractionController;
use App\Http\Controllers\Api\V1\PlaybackController;
use App\Http\Controllers\Api\V1\SubtitleFileController;
use App\Http\Controllers\Api\V1\SubscriptionPlanController;
use App\Http\Controllers\Api\V1\User\LibraryController;
use App\Http\Controllers\Api\V1\User\SubscriptionController as UserSubscriptionController;
use App\Http\Controllers\Api\V1\WatchProgressController;
use App\Http\Controllers\Api\V1\Webhook\BunnyStreamWebhookController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\OptionalSanctumAuth;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware([OptionalSanctumAuth::class])->group(function () {
    Route::get('health', function () {
        return response()->json([
            'success' => true,
            'data' => [
                'service' => 'MyanDrama API',
                'version' => 'v1',
                'status' => 'ok',
            ],
        ]);
    });

    Route::get('subscription-plans', [SubscriptionPlanController::class, 'index']);

    Route::get('home', [CatalogController::class, 'home']);
    Route::get('banners', [CatalogController::class, 'banners']);
    Route::get('categories', [CatalogController::class, 'categories']);
    Route::get('search', [CatalogController::class, 'search']);
    Route::get('series/trending', [CatalogController::class, 'trending']);
    Route::get('series/latest', [CatalogController::class, 'latest']);
    Route::get('series/popular', [CatalogController::class, 'popular']);
    Route::get('series', [CatalogController::class, 'series']);
    Route::get('series/{slug}', [CatalogController::class, 'show']);
    Route::get('series/{slug}/episodes', [CatalogController::class, 'episodes']);
    Route::get('series/{slug}/related', [CatalogController::class, 'related']);
    Route::get('episodes/{id}', [CatalogController::class, 'episode']);
    Route::post('episodes/{episode}/playback', [PlaybackController::class, 'authorizePlayback'])
        ->middleware('throttle:60,1');
    Route::get('subtitle-files/{subtitle}', [SubtitleFileController::class, 'show'])
        ->middleware('throttle:120,1');

    Route::get('series/{series}/comments', [CommentController::class, 'seriesIndex']);
    Route::get('episodes/{episode}/comments', [CommentController::class, 'episodeIndex']);
    Route::get('series/{series}/interaction-state', [InteractionController::class, 'seriesStates']);
    Route::get('episodes/{episode}/interaction-state', [InteractionController::class, 'episodeStates']);

    Route::post('webhooks/bunny-stream', BunnyStreamWebhookController::class)
        ->middleware('throttle:120,1');

    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:6,1');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:6,1');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1');

        Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
            Route::put('password', [AuthController::class, 'changePassword']);
            Route::put('profile', [AuthController::class, 'updateProfile']);
            Route::post('email/verification-notification', [AuthController::class, 'sendVerificationEmail'])
                ->middleware('throttle:6,1');
            Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
                ->middleware(['signed', 'throttle:6,1'])
                ->name('verification.verify');
        });
    });

    Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function () {
        Route::put('series/{series}/like', [InteractionController::class, 'likeSeries']);
        Route::delete('series/{series}/like', [InteractionController::class, 'unlikeSeries']);
        Route::put('series/{series}/favourite', [InteractionController::class, 'favouriteSeries']);
        Route::delete('series/{series}/favourite', [InteractionController::class, 'unfavouriteSeries']);
        Route::put('series/{series}/save', [InteractionController::class, 'saveSeries']);
        Route::delete('series/{series}/save', [InteractionController::class, 'unsaveSeries']);
        Route::post('series/{series}/comments', [CommentController::class, 'seriesStore'])
            ->middleware('throttle:20,1');

        Route::put('episodes/{episode}/like', [InteractionController::class, 'likeEpisode']);
        Route::delete('episodes/{episode}/like', [InteractionController::class, 'unlikeEpisode']);
        Route::put('episodes/{episode}/favourite', [InteractionController::class, 'favouriteEpisode']);
        Route::delete('episodes/{episode}/favourite', [InteractionController::class, 'unfavouriteEpisode']);
        Route::put('episodes/{episode}/save', [InteractionController::class, 'saveEpisode']);
        Route::delete('episodes/{episode}/save', [InteractionController::class, 'unsaveEpisode']);
        Route::post('episodes/{episode}/comments', [CommentController::class, 'episodeStore'])
            ->middleware('throttle:20,1');
        Route::get('episodes/{episode}/progress', [WatchProgressController::class, 'show']);
        Route::put('episodes/{episode}/progress', [WatchProgressController::class, 'update'])
            ->middleware('throttle:60,1');

        Route::put('comments/{comment}', [CommentController::class, 'update'])
            ->middleware('throttle:30,1');
        Route::delete('comments/{comment}', [CommentController::class, 'destroy']);
        Route::put('comments/{comment}/like', [CommentController::class, 'like']);
        Route::delete('comments/{comment}/like', [CommentController::class, 'unlike']);
        Route::post('comments/{comment}/report', [CommentController::class, 'report'])
            ->middleware('throttle:10,1');
    });

    Route::prefix('me')->middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function () {
        Route::delete('/', [AuthController::class, 'destroy']);
        Route::get('profile', [AuthController::class, 'me']);
        Route::put('profile', [AuthController::class, 'updateProfile']);
        Route::put('password', [AuthController::class, 'changePassword']);
        Route::get('subscription', [UserSubscriptionController::class, 'current']);
        Route::get('subscription/history', [UserSubscriptionController::class, 'history']);
        Route::get('favourites', [LibraryController::class, 'favourites']);
        Route::get('saved', [LibraryController::class, 'saved']);
        Route::get('likes', [LibraryController::class, 'likes']);
        Route::get('watch-history', [LibraryController::class, 'watchHistory']);
        Route::delete('watch-history', [LibraryController::class, 'clearWatchHistory']);
        Route::delete('watch-history/{id}', [LibraryController::class, 'deleteWatchHistoryItem']);
        Route::get('continue-watching', [LibraryController::class, 'continueWatching']);
        Route::get('notifications', [LibraryController::class, 'notifications']);
        Route::put('notifications/{notification}/read', [LibraryController::class, 'markNotificationRead']);
    });

    Route::prefix('admin')->group(function () {
        Route::post('auth/login', [AdminAuthController::class, 'login'])->middleware('throttle:10,1');

        Route::middleware([
            'auth:sanctum',
            EnsureAccountIsActive::class,
            EnsureAdministrator::class,
        ])->group(function () {
            Route::get('auth/me', [AdminAuthController::class, 'me']);
            Route::post('auth/logout', [AdminAuthController::class, 'logout']);

            Route::get('dashboard', AdminDashboardController::class);
            Route::get('analytics', AdminAnalyticsController::class);
            Route::get('audit-logs', [AdminAuditLogController::class, 'index']);

            Route::get('comments', [AdminCommentModerationController::class, 'index']);
            Route::post('comments/{comment}/approve', [AdminCommentModerationController::class, 'approve']);
            Route::post('comments/{comment}/hide', [AdminCommentModerationController::class, 'hide']);
            Route::delete('comments/{comment}', [AdminCommentModerationController::class, 'destroy']);

            Route::get('roles', [RoleController::class, 'index']);
            Route::get('permissions', [RoleController::class, 'permissions']);

            Route::get('users', [AdminUserController::class, 'index']);
            Route::post('users', [AdminUserController::class, 'store']);
            Route::get('users/{user}', [AdminUserController::class, 'show']);
            Route::put('users/{user}', [AdminUserController::class, 'update']);
            Route::delete('users/{user}', [AdminUserController::class, 'destroy']);
            Route::post('users/{uuid}/restore', [AdminUserController::class, 'restore']);
            Route::post('users/{user}/suspend', [AdminUserController::class, 'suspend']);
            Route::post('users/{user}/activate', [AdminUserController::class, 'activate']);
            Route::post('users/{user}/reset-password', [AdminUserController::class, 'resetPassword']);
            Route::get('users/{user}/subscriptions', [AdminSubscriptionController::class, 'indexForUser']);
            Route::post('users/{user}/subscriptions', [AdminSubscriptionController::class, 'assign']);

            Route::get('subscription-plans', [AdminSubscriptionPlanController::class, 'index']);
            Route::post('subscription-plans', [AdminSubscriptionPlanController::class, 'store']);
            Route::get('subscription-plans/{plan}', [AdminSubscriptionPlanController::class, 'show']);
            Route::put('subscription-plans/{plan}', [AdminSubscriptionPlanController::class, 'update']);
            Route::delete('subscription-plans/{plan}', [AdminSubscriptionPlanController::class, 'destroy']);

            Route::get('subscriptions/{subscription}', [AdminSubscriptionController::class, 'show']);
            Route::post('subscriptions/{subscription}/renew', [AdminSubscriptionController::class, 'renew']);
            Route::post('subscriptions/{subscription}/extend', [AdminSubscriptionController::class, 'extend']);
            Route::post('subscriptions/{subscription}/cancel', [AdminSubscriptionController::class, 'cancel']);
            Route::post('subscriptions/{subscription}/revoke', [AdminSubscriptionController::class, 'revoke']);
            Route::post('subscriptions/{subscription}/adjust-expiry', [AdminSubscriptionController::class, 'adjustExpiry']);
            Route::post('subscriptions/{subscription}/change', [AdminSubscriptionController::class, 'change']);
            Route::post('subscriptions/{subscription}/upgrade', [AdminSubscriptionController::class, 'upgrade']);

            Route::get('series', [AdminSeriesController::class, 'index']);
            Route::post('series', [AdminSeriesController::class, 'store']);
            Route::get('series/{series}', [AdminSeriesController::class, 'show']);
            Route::put('series/{series}', [AdminSeriesController::class, 'update']);
            Route::delete('series/{series}', [AdminSeriesController::class, 'destroy']);
            Route::post('series/{uuid}/restore', [AdminSeriesController::class, 'restore']);
            Route::post('series/{series}/publish', [AdminSeriesController::class, 'publish']);
            Route::post('series/{series}/unpublish', [AdminSeriesController::class, 'unpublish']);
            Route::post('series/{series}/cover', [AdminSeriesController::class, 'uploadCover']);
            Route::delete('series/{series}/cover', [AdminSeriesController::class, 'removeCover']);
            Route::get('series/{series}/episodes', [AdminEpisodeController::class, 'index']);
            Route::post('series/{series}/episodes', [AdminEpisodeController::class, 'store']);
            Route::post('series/{series}/episodes/bulk', [AdminEpisodeController::class, 'bulkStore']);
            Route::post('series/{series}/episodes/sync-all', [AdminEpisodeController::class, 'syncAll']);
            Route::post('series/{series}/episodes/publish-all', [AdminEpisodeController::class, 'publishAll']);

            Route::post('episodes/bulk-publish', [AdminEpisodeController::class, 'bulkPublish']);
            Route::post('episodes/bulk-access', [AdminEpisodeController::class, 'bulkAccess']);
            Route::post('episodes/bulk-upload', [AdminVideoUploadController::class, 'bulkBegin']);
            Route::post('bulk-import/series', [AdminBulkImportController::class, 'series']);

            Route::get('bunny/videos', [AdminBunnyController::class, 'videos']);
            Route::post('bunny/sync', [AdminBunnyController::class, 'sync']);

            Route::get('episodes/{episode}', [AdminEpisodeController::class, 'show']);
            Route::put('episodes/{episode}', [AdminEpisodeController::class, 'update']);
            Route::delete('episodes/{episode}', [AdminEpisodeController::class, 'destroy']);
            Route::post('episodes/{episode}/publish', [AdminEpisodeController::class, 'publish']);
            Route::post('episodes/{episode}/unpublish', [AdminEpisodeController::class, 'unpublish']);
            Route::post('episodes/{episode}/upload', [AdminVideoUploadController::class, 'begin']);
            Route::post('episodes/{episode}/upload/resign', [AdminVideoUploadController::class, 'resign']);
            Route::post('episodes/{episode}/import-video', [AdminVideoUploadController::class, 'import']);
            Route::post('episodes/{episode}/sync', [AdminVideoUploadController::class, 'sync']);

            Route::get('subtitle-languages', [AdminEpisodeSubtitleController::class, 'languages']);
            Route::get('episodes/{episode}/subtitles', [AdminEpisodeSubtitleController::class, 'index']);
            Route::post('episodes/{episode}/subtitles', [AdminEpisodeSubtitleController::class, 'store']);
            Route::post('episodes/{episode}/subtitles/upload', [AdminEpisodeSubtitleController::class, 'upload']);
            Route::post('episodes/{episode}/subtitles/sync', [AdminEpisodeSubtitleController::class, 'sync']);
            Route::get('subtitles/{subtitle}/content', [AdminEpisodeSubtitleController::class, 'content']);
            Route::put('subtitles/{subtitle}/content', [AdminEpisodeSubtitleController::class, 'saveContent']);
            Route::put('subtitles/{subtitle}', [AdminEpisodeSubtitleController::class, 'update']);
            Route::delete('subtitles/{subtitle}', [AdminEpisodeSubtitleController::class, 'destroy']);

            Route::get('categories', [AdminCategoryController::class, 'index']);
            Route::post('categories', [AdminCategoryController::class, 'store']);
            Route::post('categories/reorder', [AdminCategoryController::class, 'reorder']);
            Route::put('categories/{category}', [AdminCategoryController::class, 'update']);
            Route::delete('categories/{category}', [AdminCategoryController::class, 'destroy']);
            Route::post('categories/{uuid}/restore', [AdminCategoryController::class, 'restore']);

            Route::get('tags', [AdminTagController::class, 'index']);
            Route::post('tags', [AdminTagController::class, 'store']);
            Route::put('tags/{tag}', [AdminTagController::class, 'update']);
            Route::delete('tags/{tag}', [AdminTagController::class, 'destroy']);

            Route::get('banners', [AdminBannerController::class, 'index']);
            Route::post('banners', [AdminBannerController::class, 'store']);
            Route::put('banners/{banner}', [AdminBannerController::class, 'update']);
            Route::delete('banners/{banner}', [AdminBannerController::class, 'destroy']);
        });
    });
});
