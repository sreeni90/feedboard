<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\Feedback\BoardAccessController;
use App\Http\Controllers\Feedback\BoardController as PublicBoardController;
use App\Http\Controllers\Feedback\ChangelogController;
use App\Http\Controllers\Feedback\CommentController as PublicCommentController;
use App\Http\Controllers\Feedback\PostController as PublicPostController;
use App\Http\Controllers\Feedback\SubscriptionController;
use App\Http\Controllers\Feedback\VoteController;
use App\Http\Controllers\GitHubWebhookController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\Manage\BoardController as ManageBoardController;
use App\Http\Controllers\Manage\CommentController as ManageCommentController;
use App\Http\Controllers\Manage\GitHubConnectionController;
use App\Http\Controllers\Manage\GitHubLinkController;
use App\Http\Controllers\Manage\PostController as ManagePostController;
use App\Http\Controllers\Manage\ReleaseController;
use App\Http\Controllers\MembersController;
use App\Http\Controllers\Operator\OperatorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TransferOwnershipController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;

// Public pages
Route::get('/', [PublicBoardController::class, 'index'])->name('home');

// Public feedback boards: only enabled boards and approved requests are visible.
Route::prefix('b/{board}')->group(function () {
    Route::get('/', [PublicBoardController::class, 'show'])->name('boards.show');
    Route::get('/roadmap', [PublicBoardController::class, 'roadmap'])->name('boards.roadmap');
    Route::get('/changelog', [ChangelogController::class, 'index'])->name('boards.changelog');
    Route::get('/changelog/{changelog}', [ChangelogController::class, 'show'])->name('boards.release');
    Route::get('/posts/{post}', [PublicPostController::class, 'show'])->whereNumber('post')->name('posts.show');
    Route::post('/posts', [PublicPostController::class, 'store'])->middleware(['auth', 'verified', 'throttle:feedback'])->name('posts.store');
    Route::post('/subscriptions', [SubscriptionController::class, 'store'])->middleware('throttle:subscribe')->name('subscriptions.store');
    Route::delete('/subscriptions', [SubscriptionController::class, 'destroy'])->middleware(['auth', 'throttle:feedback'])->name('subscriptions.destroy');
});

// Email updates: double opt-in and one-click unsubscribe. The token in the address is the proof.
Route::middleware('throttle:tokens')->group(function () {
    Route::get('/subscriptions/confirm/{token}', [SubscriptionController::class, 'confirmShow'])->name('subscriptions.confirm.show');
    Route::post('/subscriptions/confirm/{token}', [SubscriptionController::class, 'confirm'])->name('subscriptions.confirm');
    Route::get('/unsubscribe/{token}', [SubscriptionController::class, 'unsubscribeShow'])->name('unsubscribe.show');
    Route::post('/unsubscribe/{token}', [SubscriptionController::class, 'unsubscribe'])->name('unsubscribe.store');
    Route::post('/unsubscribe/{token}/all', [SubscriptionController::class, 'unsubscribeEverywhere'])->name('unsubscribe.everywhere');
    Route::get('/board-access/{token}', [BoardAccessController::class, 'show'])->name('board-access.show');
});

// GitHub calls this for issue and comment events. Every delivery must carry a valid signature.
Route::post('/github/webhook/{key}', GitHubWebhookController::class)->where('key', '[A-Za-z0-9]{32}')->middleware('throttle:github-webhook')->name('github.webhook');

Route::middleware(['auth', 'verified', 'throttle:feedback'])->group(function () {
    Route::put('/posts/{post}/vote', [VoteController::class, 'update'])->whereNumber('post')->name('votes.update');
    Route::delete('/posts/{post}/vote', [VoteController::class, 'destroy'])->whereNumber('post')->name('votes.destroy');
    Route::post('/posts/{post}/comments', [PublicCommentController::class, 'store'])->whereNumber('post')->name('comments.store');
});

// Installer: closed until a setup secret exists, closed for good after setup.
Route::prefix('install')->name('install.')->group(function () {
    Route::get('/', [InstallController::class, 'show'])->name('show');
    Route::post('/unlock', [InstallController::class, 'unlock'])->middleware('throttle:installer')->name('unlock');
    Route::post('/', [InstallController::class, 'store'])->middleware('throttle:installer')->name('store');
});

// Guests
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:auth-mail')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:auth-mail')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'exchange'])->name('password.reset');
    Route::get('/reset-password', [PasswordResetController::class, 'edit'])->name('password.reset.form');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:auth-mail')->name('password.update');
});

// Invitations: the emailed token is exchanged for the session, then accepted by POST.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:invitations')->name('invitations.show');
Route::get('/invitation', [InvitationController::class, 'accept'])->name('invitations.accept.show');
Route::post('/invitation', [InvitationController::class, 'store'])->middleware(['auth', 'verified', 'throttle:invitations'])->name('invitations.accept');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'show'])->middleware('signed')->name('verification.verify');
    Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:auth-mail'])->name('verification.confirm');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:auth-mail')->name('verification.send');

    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:auth-mail')->name('password.confirm.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::get('/workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/workspaces/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');

    Route::middleware('operator')->prefix('operator')->name('operator.')->group(function () {
        Route::get('/', [OperatorController::class, 'show'])->name('show');
        Route::put('/', [OperatorController::class, 'update'])->name('update');
        Route::post('/test-mail', [OperatorController::class, 'testMail'])->middleware('throttle:auth-mail')->name('test-mail');
    });

    // Workspace routes resolve {ws} through the user's active membership.
    Route::prefix('w/{ws}')->middleware('workspace')->group(function () {
        Route::get('/', [WorkspaceController::class, 'show'])->name('workspaces.show');
        Route::get('/members', MembersController::class)->name('workspaces.members');
        Route::get('/settings', WorkspaceSettingsController::class)->name('workspaces.settings');
        Route::post('/transfer', TransferOwnershipController::class)->middleware('recent.password')->name('workspaces.transfer');
        Route::delete('/', [WorkspaceController::class, 'destroy'])->middleware('recent.password')->name('workspaces.destroy');

        Route::get('/files', [AttachmentController::class, 'index'])->name('files.index');
        Route::post('/files', [AttachmentController::class, 'store'])->name('files.store');
        Route::get('/files/{attachment}', [AttachmentController::class, 'download'])->whereNumber('attachment')->name('files.download');
        Route::delete('/files/{attachment}', [AttachmentController::class, 'destroy'])->whereNumber('attachment')->name('files.destroy');

        Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');
        Route::get('/activity/export', [ActivityController::class, 'export'])->name('activity.export');

        // Feedback management (managers and the owner).
        Route::get('/boards', [ManageBoardController::class, 'index'])->name('manage.boards.index');
        Route::get('/boards/create', [ManageBoardController::class, 'create'])->name('manage.boards.create');
        Route::post('/boards', [ManageBoardController::class, 'store'])->name('manage.boards.store');
        Route::get('/boards/{board}', [ManageBoardController::class, 'edit'])->whereNumber('board')->name('manage.boards.edit');
        Route::put('/boards/{board}', [ManageBoardController::class, 'update'])->whereNumber('board')->name('manage.boards.update');
        Route::post('/boards/{board}/categories', [ManageBoardController::class, 'storeCategory'])->whereNumber('board')->name('manage.categories.store');
        Route::delete('/boards/{board}/categories/{category}', [ManageBoardController::class, 'destroyCategory'])->whereNumber(['board', 'category'])->name('manage.categories.destroy');
        Route::post('/boards/{board}/viewers', [ManageBoardController::class, 'storeViewers'])->whereNumber('board')->name('manage.viewers.store');
        Route::delete('/boards/{board}/viewers/{viewer}', [ManageBoardController::class, 'destroyViewer'])->whereNumber(['board', 'viewer'])->name('manage.viewers.destroy');
        Route::put('/boards/{board}/github', [GitHubConnectionController::class, 'update'])->whereNumber('board')->name('manage.github.update');
        Route::post('/boards/{board}/github/secret', [GitHubConnectionController::class, 'secret'])->whereNumber('board')->name('manage.github.secret');
        Route::delete('/boards/{board}/github', [GitHubConnectionController::class, 'destroy'])->whereNumber('board')->name('manage.github.destroy');
        Route::post('/posts/{post}/github', [GitHubLinkController::class, 'store'])->whereNumber('post')->name('manage.github.link');
        Route::delete('/posts/{post}/github', [GitHubLinkController::class, 'destroy'])->whereNumber('post')->name('manage.github.unlink');
        Route::get('/moderation', [ManagePostController::class, 'queue'])->name('manage.moderation');
        Route::get('/posts', [ManagePostController::class, 'index'])->name('manage.posts.index');
        Route::get('/posts/{post}', [ManagePostController::class, 'show'])->whereNumber('post')->name('manage.posts.show');
        Route::patch('/posts/{post}', [ManagePostController::class, 'update'])->whereNumber('post')->name('manage.posts.update');
        Route::patch('/comments/{comment}', [ManageCommentController::class, 'update'])->whereNumber('comment')->name('manage.comments.update');
        Route::get('/releases', [ReleaseController::class, 'index'])->name('manage.releases');
        Route::post('/releases', [ReleaseController::class, 'store'])->name('manage.releases.store');

        Route::post('/deliveries/{delivery}/retry', [DeliveryController::class, 'retry'])->whereNumber('delivery')->name('deliveries.retry');
    });
});
