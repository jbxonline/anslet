<?php

use Anslet\Http\Controllers\BrandingController;
use Anslet\Http\Controllers\ChannelController;
use Anslet\Http\Controllers\DesktopController;
use Anslet\Http\Controllers\DirectMessageController;
use Anslet\Http\Controllers\EditorAssetController;
use Anslet\Http\Controllers\FaqController;
use Anslet\Http\Controllers\ForumController;
use Anslet\Http\Controllers\ForumMessageController;
use Anslet\Http\Controllers\IconAssetController;
use Anslet\Http\Controllers\IncomingWebhookController;
use Anslet\Http\Controllers\KnowledgeBaseController;
use Anslet\Http\Controllers\KnowledgeBaseEditorController;
use Anslet\Http\Controllers\McpAuthorizationController;
use Anslet\Http\Controllers\McpConnectionController;
use Anslet\Http\Controllers\McpOAuthController;
use Anslet\Http\Controllers\MentionController;
use Anslet\Http\Controllers\PersonalSettingsController;
use Anslet\Http\Controllers\ProfileController;
use Anslet\Http\Controllers\RealtimeController;
use Anslet\Http\Controllers\RoleController;
use Anslet\Http\Controllers\RoleUserController;
use Anslet\Http\Controllers\SectionController;
use Anslet\Http\Controllers\SettingsController;
use Anslet\Http\Controllers\SlackWebhookController;
use Anslet\Http\Controllers\TicketController;
use Anslet\Http\Controllers\TicketEmailController;
use Anslet\Http\Middleware\AuthenticateMcp;
use Anslet\Http\Middleware\DesktopSession;
use Anslet\Http\Middleware\EnsureAdmin;
use Anslet\Http\Middleware\EnsureCanManageRoles;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Http\Middleware\EnsureDesktopEnabled;
use Anslet\Http\Middleware\EnsureFaqSection;
use Anslet\Http\Middleware\EnsureForum;
use Anslet\Http\Middleware\EnsureMcpEnabled;
use Anslet\Mcp\AnsletServer;
use Anslet\Models\Section;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;

Route::middleware(EnsureMcpEnabled::class)->group(function () {
    $path = Section::urlPrefix().'api/mcp';
    Mcp::web($path, AnsletServer::class)
        ->withoutMiddleware(AddWwwAuthenticateHeader::class)
        ->middleware([AuthenticateMcp::class, 'throttle:120,1,anslet-mcp'])->name('anslet.mcp');

    // Keep discovery specific to this resource so the host can run its own OAuth server too.
    Route::get('/.well-known/oauth-protected-resource'.$path, [McpOAuthController::class, 'resource'])->name('anslet.mcp.resource');
    Route::get('/.well-known/oauth-authorization-server'.$path, [McpOAuthController::class, 'metadata'])->name('anslet.mcp.metadata');
    Route::post($path.'/register', [McpOAuthController::class, 'register'])->middleware('throttle:10,1,anslet-register')->name('anslet.mcp.register');
    Route::post($path.'/token', [McpOAuthController::class, 'token'])->middleware('throttle:60,1,anslet-token')->name('anslet.mcp.token');
    Route::middleware(['web', 'auth'])->group(function () use ($path) {
        Route::get($path.'/authorize', [McpAuthorizationController::class, 'show'])->name('anslet.mcp.authorize');
        Route::post($path.'/authorize', [McpAuthorizationController::class, 'decide'])->name('anslet.mcp.decide');
    });
});

// Signed, stateless delivery. Never use the browser session for mail authentication.
Route::post(Section::urlPrefix().'api/tickets/inbound', TicketEmailController::class)
    ->name('anslet.tickets.inbound');

// The secret in the URL is the only credential. No browser session or CSRF middleware.
Route::post(Section::urlPrefix().'hooks/slack/{token}', SlackWebhookController::class)
    ->where('token', '[a-f0-9]{64}')->name('anslet.webhooks.slack');

Route::middleware([EnsureDesktopEnabled::class, 'web', 'throttle:60,1,anslet-desktop'])
    ->prefix(Section::urlPrefix().'account/desktop')->name('anslet.desktop.')
    ->controller(DesktopController::class)->group(function () {
        // Only a host browser login can approve another device or manage the list.
        Route::middleware('auth')->group(function () {
            Route::get('authorize', 'show')->name('authorize');
            Route::post('authorize', 'decide')->name('decide');
            Route::get('devices', 'devices')->name('devices');
            Route::delete('devices/{device}', 'revoke')->whereNumber('device')->name('revoke');
        });
        Route::get('session', 'status')->middleware(DesktopSession::class)->name('session');
        Route::post('session', 'exchange')->middleware('throttle:15,1,anslet-exchange')->name('exchange');
        Route::delete('session', 'disconnect')->middleware(DesktopSession::class)->name('disconnect');
    });

Route::middleware(['web', DesktopSession::class, 'auth', EnsureAdmin::class])
    ->prefix(config('anslet.dashboard.path'))
    ->name('anslet.')
    ->group(function () {
        Route::get('/', [SectionController::class, 'index'])->name('dashboard');
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::get('branding', [BrandingController::class, 'edit'])->name('branding.edit');
        Route::put('branding', [BrandingController::class, 'update'])->name('branding.update');
        Route::middleware(EnsureCanManageRoles::class)->group(function () {
            Route::resource('roles', RoleController::class)->except('show');
            Route::get('roles/{role}/delete', [RoleController::class, 'confirmDeletion'])->name('roles.delete');
            Route::get('roles/{role}/users', [RoleUserController::class, 'index'])->name('roles.users');
            Route::post('roles/{role}/users', [RoleUserController::class, 'update'])->name('roles.users.update');
        });
        Route::put('sections/order', [SectionController::class, 'reorder'])->name('sections.reorder');
        Route::resource('sections', SectionController::class)->only('store', 'edit', 'update');

        Route::prefix('sections/{section}')->scopeBindings()->group(function () {
            Route::resource('webhooks', IncomingWebhookController::class)->except('show', 'create');
            Route::post('webhooks/{webhook}/regenerate', [IncomingWebhookController::class, 'regenerate'])->name('webhooks.regenerate');
        });

        Route::get('sections/{section}/knowledge-base/{path?}', [KnowledgeBaseController::class, 'redirect'])
            ->where('path', '.+')->name('knowledge-base.index');

        Route::prefix('sections/{section}')->scopeBindings()->middleware(EnsureFaqSection::class)->group(function () {
            Route::resource('faqs', FaqController::class)->except('show');
            Route::patch('faqs/{faq}/publication', [FaqController::class, 'publication'])->name('faqs.publication');
            Route::get('faqs/{faq}/delete', [FaqController::class, 'confirmDeletion'])->name('faqs.delete');
        });
    });

Route::middleware(['web', DesktopSession::class])
    ->prefix(Section::urlPrefix())
    ->name('anslet.')
    ->group(function () {
        // The shared header also appears on public reader pages.
        Route::get('account/assets/logo/{logo}', [BrandingController::class, 'logo'])
            ->whereUuid('logo')->name('branding.logo');

        Route::middleware('auth')->group(function () {
            Route::get('account/agents', [McpConnectionController::class, 'index'])->name('agents.index');
            Route::delete('account/agents/{connection}', [McpConnectionController::class, 'destroy'])
                ->whereNumber('connection')->name('agents.destroy');
            Route::get('account/assets/realtime.js', [RealtimeController::class, 'script'])->name('realtime.script');
            Route::get('account/assets/emoji.json', [DirectMessageController::class, 'emoji'])->name('direct.emoji');
            Route::post('account/realtime/auth', [RealtimeController::class, 'authorize'])->name('realtime.auth');
            Route::get('account/realtime/unread', [RealtimeController::class, 'unread'])->name('realtime.unread');
            Route::get('account/assets/icons/{asset}', IconAssetController::class)
                ->where('asset', 'catalog\.json|(?:solid|brands)\.woff2')->name('icons');
            Route::get('account/assets/editor.{extension}', EditorAssetController::class)
                ->whereIn('extension', ['js', 'css'])->name('editor');
            if ($avatar = config('anslet.desktop.avatar_action')) {
                Route::get('account/desktop/avatar', $avatar)->middleware(EnsureDesktopEnabled::class)->name('desktop.avatar');
            }
            Route::get('account/settings', [PersonalSettingsController::class, 'edit'])->name('personal.edit');
            Route::put('account/settings', [PersonalSettingsController::class, 'update'])->name('personal.update');
            Route::get('account/profile', [ProfileController::class, 'edit'])->name('profile.edit');
            Route::put('account/profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::get('account/profile/avatar', [ProfileController::class, 'avatar'])->name('profile.avatar');
            Route::get('account/notifications', [MentionController::class, 'index'])->name('notifications.index');
            Route::post('account/notifications/{notification}', [MentionController::class, 'open'])
                ->whereNumber('notification')->name('notifications.open');
        });
    });

Route::middleware(['web', DesktopSession::class, EnsureCanViewSection::class])
    ->prefix('{section:route_path}')
    ->where(['section' => preg_quote(ltrim(Section::urlPrefix(), '/'), '#').'[^/]+'])
    ->name('anslet.')
    ->group(function () {
        Route::get('/', [SectionController::class, 'show'])->name('sections.show');
        Route::get('articles/images/{image}', [KnowledgeBaseEditorController::class, 'image'])
            ->where('image', '[0-9a-f]{64}')->name('articles.image');
        Route::prefix('articles')->middleware('auth')->controller(KnowledgeBaseEditorController::class)
            ->where(['article' => '[0-9a-f]{64}'])->name('articles.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('create', 'edit')->name('create');
                Route::post('images', 'upload')->name('upload');
                Route::post('/', 'save')->name('store');
                Route::get('{article}/edit', 'edit')->name('edit');
                Route::put('{article}', 'save')->name('update');
                Route::delete('{article}', 'destroy')->middleware(EnsureAdmin::class)->name('destroy');
            });
        Route::get('mentions', [MentionController::class, 'suggestions'])->middleware('auth')->name('mentions');
        Route::prefix('direct')->middleware('auth')->controller(DirectMessageController::class)
            ->name('direct.')->group(function () {
                Route::get('/', 'contacts')->name('contacts');
                Route::get('{member}', 'show')->name('show');
                Route::get('{member}/avatar', 'avatar')->name('avatar');
                Route::get('{member}/messages', 'messages')->name('messages');
                Route::post('{member}/messages', 'store')->name('store');
                Route::post('{member}/messages/{message}/reactions', 'react')->whereNumber('message')->name('react');
            });
        Route::prefix('tickets')->middleware('auth')->controller(TicketController::class)
            ->where(['ticket' => '[0-9]+'])->name('tickets.')->group(function () {
                Route::get('create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('{ticket}', 'show')->name('show');
                Route::post('{ticket}/messages', 'reply')->name('reply');
                Route::patch('{ticket}', 'update')->name('update');
            });
        Route::get('messages', [ChannelController::class, 'messages'])->name('chat.messages');
        Route::post('messages', [ChannelController::class, 'store'])->middleware('auth')->name('chat.store');
        Route::prefix('updates')->controller(ChannelController::class)
            ->where(['entry' => '[0-9]+'])->name('feed.')->group(function () {
                Route::get('/', 'updates')->name('updates');
                Route::get('{entry}', 'index')->name('thread');
                Route::get('{entry}/replies', 'replies')->name('replies');
                Route::post('{entry}/replies', 'reply')->middleware('auth')->name('reply');
                Route::post('{entry}/reactions', 'react')->middleware('auth')->name('react');
            });
        Route::prefix('topics')->middleware(EnsureForum::class)
            ->where(['topic' => '[0-9]+', 'message' => '[0-9]+'])->name('topics.')->group(function () {
                Route::get('create', [ForumController::class, 'create'])->middleware('auth')->name('create');
                Route::post('/', [ForumController::class, 'store'])->middleware('auth')->name('store');
                Route::get('{topic}', [ForumController::class, 'show'])->name('show');
                Route::patch('{topic}', [ForumController::class, 'update'])->middleware(['auth', EnsureAdmin::class])->name('update');
                Route::put('{topic}/subscription', [ForumController::class, 'subscription'])->middleware('auth')->name('subscription');
                Route::get('{topic}/messages', [ForumController::class, 'messages'])->name('messages');
                Route::post('{topic}/messages', [ForumController::class, 'reply'])->middleware('auth')->name('reply');
                Route::get('reports', [ForumMessageController::class, 'reports'])->middleware(['auth', EnsureAdmin::class])->name('reports');
                Route::prefix('{topic}/messages/{message}')->middleware('auth')->controller(ForumMessageController::class)->group(function () {
                    Route::patch('answer', 'answer')->name('answer');
                    Route::post('report', 'report')->name('report');
                    Route::patch('moderation', 'moderate')->middleware(EnsureAdmin::class)->name('moderate');
                });
            });
        Route::get('{path}', [KnowledgeBaseController::class, 'redirect'])
            ->where('path', '.+\.(?i:md|markdown)')->name('knowledge-base.show');
        Route::get('browse/{path}', [KnowledgeBaseController::class, 'index'])
            ->where('path', '.+')->name('knowledge-base.browse');
        Route::get('read/{path}', [KnowledgeBaseController::class, 'show'])
            ->where('path', '.+')->name('knowledge-base.read');
    });
