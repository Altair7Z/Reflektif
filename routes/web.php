<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminReflectionPromptController;
use App\Http\Controllers\AdminTagController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AiInteractionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ContentReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoogleConnectionController;
use App\Http\Controllers\JournalEntryController;
use App\Http\Controllers\JournalFollowupController;
use App\Http\Controllers\JournalRecallController;
use App\Http\Controllers\ModerationActionController;
use App\Http\Controllers\ModerationReportController;
use App\Http\Controllers\PublicGardenController;
use App\Http\Controllers\ReflectionGoalController;
use App\Http\Controllers\UserSettingsController;
use Illuminate\Support\Facades\Route;

// Halaman publik & tamu
Route::get('/', [PublicGardenController::class, 'home'])->name('home');
Route::get('/public-garden', [PublicGardenController::class, 'index'])->name('public-garden');
Route::get('/public-garden/{journalEntry}', [PublicGardenController::class, 'show'])->name('public-garden.show');
Route::get('/profil-penulis/{username?}', [PublicGardenController::class, 'author'])->name('profil-penulis-guest');

// Kelompok route autentikasi khusus tamu (guest) dengan rate limiter
Route::middleware(['guest'])->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->name('register.store')
        ->middleware('throttle:register');

    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->name('login.store')
        ->middleware('throttle:login');
});

// Logout tetap dapat diakses akun terautentikasi meskipun status akun sedang diblokir
Route::post('/logout', [AuthController::class, 'logout'])
    ->name('logout')
    ->middleware('auth');

// Kelompok route khusus pengguna terautentikasi dengan peran member
Route::middleware(['auth', 'role:member'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Journal Recall & ringkasan AI (ditempatkan sebelum resource journals agar tidak tertangkap {journalEntry})
    Route::get('/journals/recall', [JournalRecallController::class, 'index'])
        ->name('journals.recall.index');
    Route::post('/journals/{journalEntry}/recall/summary', [JournalRecallController::class, 'summarize'])
        ->name('journals.recall.summary')
        ->middleware('throttle:ai-recap');

    // Jurnal harian, follow-up pemilik, serta interaksi Socratic AI
    Route::resource('journals', JournalEntryController::class)
        ->parameters(['journals' => 'journalEntry'])
        ->except(['destroy']);
    Route::get('/journals/{journalEntry}/pdf', [JournalEntryController::class, 'exportPdf'])
        ->name('journals.export-pdf');
    Route::patch('/journals/{journalEntry}/archive', [JournalEntryController::class, 'archive'])
        ->name('journals.archive');
    Route::patch('/journals/{journalEntry}/visibility', [JournalEntryController::class, 'updateVisibility'])
        ->name('journals.visibility');

    Route::post('/journals/{journalEntry}/followups', [JournalFollowupController::class, 'store'])
        ->name('journals.followups.store');

    Route::get('/journals/{journalEntry}/ai-interactions', [AiInteractionController::class, 'index'])
        ->name('journals.ai-interactions.index');
    Route::post('/journals/{journalEntry}/ai-interactions', [AiInteractionController::class, 'store'])
        ->name('journals.ai-interactions.store')
        ->middleware('throttle:ai-socratic');

    // Komentar & pelaporan konten komunitas
    Route::post('/comments', [CommentController::class, 'store'])
        ->name('comments.store')
        ->middleware('throttle:comments');
    Route::patch('/comments/{comment}', [CommentController::class, 'update'])
        ->name('comments.update');
    Route::put('/comments/{comment}', [CommentController::class, 'update']);
    Route::post('/reports', [ContentReportController::class, 'store'])
        ->name('reports.store')
        ->middleware('throttle:reports');

    // Tujuan refleksi pribadi (tanpa hard delete, gunakan archive)
    Route::resource('goals', ReflectionGoalController::class)
        ->parameters(['goals' => 'reflectionGoal'])
        ->except(['destroy']);
    Route::patch('/goals/{reflectionGoal}/archive', [ReflectionGoalController::class, 'archive'])
        ->name('goals.archive');

    // Agenda pribadi harian & mingguan serta sinkronisasi Google Calendar
    Route::post('/agendas', [AgendaController::class, 'store'])
        ->name('agendas.store');
    Route::patch('/agendas/{agenda}/toggle', [AgendaController::class, 'toggle'])
        ->name('agendas.toggle');
    Route::post('/agendas/{agenda}/sync', [AgendaController::class, 'sync'])
        ->name('agendas.sync');
    Route::delete('/agendas/{agenda}', [AgendaController::class, 'destroy'])
        ->name('agendas.destroy');

    // Pengaturan notifikasi recall & koneksi Google OAuth
    Route::get('/settings/recall', [UserSettingsController::class, 'edit'])
        ->name('settings.recall.edit');
    Route::put('/settings/recall', [UserSettingsController::class, 'update'])
        ->name('settings.recall.update');
    Route::patch('/settings/recall', [UserSettingsController::class, 'update']);
    Route::put('/settings/password', [UserSettingsController::class, 'updatePassword'])
        ->name('settings.password.update');

    Route::get('/settings/google', [GoogleConnectionController::class, 'show'])
        ->name('settings.google.show');
    Route::post('/settings/google/connect', [GoogleConnectionController::class, 'redirect'])
        ->name('settings.google.redirect');
    Route::get('/settings/google/callback', [GoogleConnectionController::class, 'callback'])
        ->name('settings.google.callback');
});

// Kelompok route ruang kerja moderasi bersama admin dan moderator
Route::middleware(['auth', 'role:admin,moderator'])
    ->prefix('moderation')
    ->name('moderation.')
    ->group(function () {
        Route::get('/reports', [ModerationReportController::class, 'index'])
            ->name('reports.index');
        Route::get('/reports/{contentReport}', [ModerationReportController::class, 'show'])
            ->name('reports.show');
        Route::patch('/reports/{contentReport}/assign', [ModerationReportController::class, 'assign'])
            ->name('reports.assign');
        Route::patch('/reports/{contentReport}/unassign', [ModerationReportController::class, 'unassign'])
            ->name('reports.unassign');
        Route::patch('/reports/{contentReport}/status', [ModerationReportController::class, 'updateStatus'])
            ->name('reports.update-status');

        Route::get('/actions', [ModerationActionController::class, 'index'])
            ->name('actions.index');
        Route::post('/actions', [ModerationActionController::class, 'store'])
            ->name('actions.store');
    });

// Kelompok route administrasi sistem khusus admin
Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::patch('/users/{user}/roles', [AdminUserController::class, 'updateRoles'])->name('users.roles.update');

        Route::resource('prompts', AdminReflectionPromptController::class)
            ->parameters(['prompts' => 'reflectionPrompt'])
            ->except(['show', 'destroy']);
        Route::patch('/prompts/{reflectionPrompt}/deactivate', [AdminReflectionPromptController::class, 'deactivate'])
            ->name('prompts.deactivate');
        Route::delete('/prompts/{reflectionPrompt}/purge', [AdminReflectionPromptController::class, 'purge'])
            ->name('prompts.purge');

        Route::resource('tags', AdminTagController::class)
            ->except(['show', 'destroy']);
        Route::patch('/tags/{tag}/deactivate', [AdminTagController::class, 'deactivate'])
            ->name('tags.deactivate');
        Route::delete('/tags/{tag}/purge', [AdminTagController::class, 'purge'])
            ->name('tags.purge');
    });
