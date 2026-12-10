<?php

use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\Workspace\AdminExaminationController;
use App\Http\Controllers\Workspace\AssessmentAccessController;
use App\Http\Controllers\Workspace\StudentExaminationController;
use App\Http\Controllers\Workspace\GuestAssessmentController;
use App\Http\Controllers\EditorMediaController;
use App\Http\Controllers\PublicHelpController;
use App\Http\Controllers\PublicDocumentController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Auth\AccountPasskeyController;
use App\Http\Controllers\Auth\AccountSecurityController;
use App\Http\Controllers\Auth\GoogleSignInController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\Workspace\AdminSocialAuthController;
use Laravel\Passkeys\Http\Controllers\PasskeyLoginController;
use Laravel\Passkeys\Http\Controllers\PasskeyRegistrationController;
use App\Http\Controllers\Auth\PasswordRecoveryController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\UserInvitationController;
use App\Http\Controllers\BrandAssetController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CertificateVerificationController;
use App\Http\Controllers\CefrController;
use App\Http\Controllers\InformationController;
use App\Http\Controllers\PublicContactController;
use App\Http\Controllers\PublicAuthorController;
use App\Http\Controllers\LearningHubController;
use App\Http\Controllers\Workspace\AdminContactInquiryController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\PublicCourseController;
use App\Http\Controllers\PublicArticleController;
use App\Http\Controllers\PublicPeopleController;
use App\Http\Controllers\Workspace\PublicProfileController;
use App\Http\Controllers\Workspace\AdminPublicProfileController;
use App\Http\Controllers\Workspace\AdminCategoryController;
use App\Http\Controllers\Workspace\AdminRecordsController;
use App\Http\Controllers\Workspace\AdminUserController;
use App\Http\Controllers\Workspace\AdminUserInvitationController;
use App\Http\Controllers\Workspace\AdminUserActionsController;
use App\Http\Controllers\Workspace\AdminCourseController;
use App\Http\Controllers\Workspace\AdminLearningRecordController;
use App\Http\Controllers\Workspace\AdminCourseRevisionController;
use App\Http\Controllers\Workspace\AdminCurriculumController;
use App\Http\Controllers\Workspace\AdminCourseResourceController;
use App\Http\Controllers\Workspace\AdminAppearanceController;
use App\Http\Controllers\Workspace\AdminBrandingController;
use App\Http\Controllers\Workspace\AdminSystemSettingsController;
use App\Http\Controllers\Workspace\AdminSmtpController;
use App\Http\Controllers\Workspace\AdminReviewController;
use App\Http\Controllers\Workspace\StudentEnrollmentController;
use App\Http\Controllers\Workspace\StudentSavedCourseController;
use App\Http\Controllers\Workspace\StudentPlannerController;
use App\Http\Controllers\Workspace\StudentNoteController;
use App\Http\Controllers\Workspace\InstructorInsightsController;
use App\Http\Controllers\Workspace\InstructorFeedbackTemplateController;
use App\Http\Controllers\Workspace\AdminCurriculumHistoryController;
use App\Http\Controllers\Workspace\StudentProgressController;
use App\Http\Controllers\Workspace\StudentLessonQuizController;
use App\Http\Controllers\Workspace\StudentCourseResourceController;
use App\Http\Controllers\Workspace\LessonConversationController;
use App\Http\Controllers\Workspace\CourseSupportSettingsController;
use App\Http\Controllers\Workspace\StudentPracticeController;
use App\Http\Controllers\Workspace\AdminQuizController;
use App\Http\Controllers\Workspace\AdminLearningReportController;
use App\Http\Controllers\Workspace\AdminEditorialController;
use App\Http\Controllers\Workspace\AdminPostTermController;
use App\Http\Controllers\Workspace\AdminEditorialReviewController;
use App\Http\Controllers\Workspace\DeveloperController;
use App\Http\Controllers\Workspace\DeveloperTokenController;
use App\Http\Controllers\Workspace\NotificationController;
use App\Http\Controllers\Workspace\ProfileController;
use App\Http\Controllers\Workspace\StudentResourcesController;
use App\Http\Controllers\Workspace\WorkspaceController;
use App\Http\Controllers\Workspace\AdminInstructorController;
use App\Http\Controllers\Workspace\AdminHomeworkReviewController;
use App\Http\Controllers\Workspace\AdminAcademicController;
use App\Http\Controllers\Workspace\InstructorTeachingController;
use App\Http\Controllers\Workspace\InstructorHomeworkController;
use App\Http\Controllers\Workspace\InstructorGradingController;
use App\Http\Controllers\Workspace\StudentHomeworkController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\McpOAuthDiscoveryController;

// The Passport authorization flow is isolated under /mcp/oauth and
// remains behind hard-disabled Phase 2B acceptance gates.
Route::middleware(['mcp.oauth.stage', 'throttle:20,1'])->prefix('mcp/oauth')->group(function (): void {
    Route::get('/authorize', [\App\Http\Controllers\Api\McpOAuthAuthorizationController::class, 'authorize'])
        ->middleware(['auth', 'password.confirm', 'mcp.oauth.admin', 'mcp.oauth.params:authorize'])
        ->name('mcp.oauth.authorize');
    Route::post('/authorize', [\Laravel\Passport\Http\Controllers\ApproveAuthorizationController::class, 'approve'])
        ->middleware(['auth', 'password.confirm', 'mcp.oauth.admin'])
        ->name('passport.authorizations.approve');
    Route::delete('/authorize', [\Laravel\Passport\Http\Controllers\DenyAuthorizationController::class, 'deny'])
        ->middleware(['auth', 'password.confirm', 'mcp.oauth.admin'])
        ->name('passport.authorizations.deny');
});

Route::middleware(['auth', 'password.confirm', 'mcp.oauth.stage', 'mcp.oauth.admin'])
    ->prefix('dashboard/system-settings/mcp/oauth')->group(function (): void {
        Route::get('/tokens', [\App\Http\Controllers\Workspace\McpOAuthTokenManagementController::class, 'index'])
            ->name('mcp.oauth.tokens.index');
        Route::delete('/tokens/{token}', [\App\Http\Controllers\Workspace\McpOAuthTokenManagementController::class, 'revoke'])
            ->middleware('throttle:10,1')->name('mcp.oauth.tokens.revoke');
    });

// OAuth Phase 2A: discovery is disabled until a reviewed OAuth provider exists.
Route::get('/.well-known/oauth-protected-resource', [McpOAuthDiscoveryController::class, 'protectedResource'])
    ->middleware('throttle:30,1')->name('mcp.oauth.metadata.resource');
// RFC 9728 path-aware discovery alias; identical gate and metadata.
Route::get('/.well-known/oauth-protected-resource/api/mcp/oauth', [McpOAuthDiscoveryController::class, 'protectedResource'])
    ->middleware('throttle:30,1')->name('mcp.oauth.metadata.resource.path');
Route::get('/.well-known/oauth-authorization-server', [McpOAuthDiscoveryController::class, 'authorizationServer'])
    ->middleware('throttle:30,1')->name('mcp.oauth.metadata.authorization-server');


Route::get('/install', [InstallController::class, 'index'])->name('install.index');
Route::post('/install/unlock', [InstallController::class, 'unlock'])
    ->middleware('throttle:5,1')->name('install.unlock');
Route::post('/install/complete', [InstallController::class, 'complete'])
    ->middleware('throttle:3,1')->name('install.complete');

Route::get('/', [CatalogController::class, 'home'])->middleware('cache.headers:private;no_store')->name('home');
Route::get('/search', [CatalogController::class, 'search'])->middleware('cache.headers:private;no_store')->name('public.search');
Route::get('/promo-player/media/{media}', [\App\Http\Controllers\Workspace\AdminPromoPlayerController::class, 'media'])
    ->whereUuid('media')->name('promo-player.media');
Route::get('/brand/assets/{slot}/{version}', [BrandAssetController::class, 'image'])
    ->where('version', '[0-9A-HJKMNP-TV-Z]{26}')->name('brand.asset');
Route::get('/brand/platform.webmanifest', [BrandAssetController::class, 'manifest'])->name('brand.manifest');
Route::get('/instructors', [PublicPeopleController::class, 'instructors'])->name('instructors.index');
Route::get('/instructors/{profile}', [PublicPeopleController::class, 'instructor'])->name('instructors.show');
Route::get('/students', [PublicPeopleController::class, 'students'])->name('students.index');
Route::get('/students/{profile}', [PublicPeopleController::class, 'student'])->name('students.show');
Route::get('/courses', [PublicCourseController::class, 'index'])->middleware('cache.headers:private;no_store')->name('courses.index');
Route::get('/courses/{course:slug}', [PublicCourseController::class, 'show'])->name('courses.show');
require __DIR__.'/student-library.php';
Route::get('/reading', [LearningHubController::class,'reading'])->name('learning.reading');
Route::get('/exam-catalog', [LearningHubController::class,'exams'])->name('learning.exams');
Route::get('/exam-catalog/{course:slug}', [LearningHubController::class,'exam'])->name('learning.exam.show');
Route::get('/assessments/exams', [AssessmentAccessController::class, 'catalog'])->middleware('cache.headers:private;no_store')->name('assessments.exams');
Route::get('/assessments/quizzes', [AssessmentAccessController::class, 'catalog'])->middleware('cache.headers:private;no_store')->name('assessments.quizzes');
Route::get('/assessments/{exam}', [AssessmentAccessController::class, 'show'])->name('assessments.show');
Route::prefix('specialized-exams')->name('specialized-exams.')->controller(StudentExaminationController::class)->group(function (): void {
    Route::get('/attempts/{attempt}', 'showSpecialized')->whereNumber('attempt')->name('attempts.show');
    Route::post('/attempts/{attempt}', 'submitStandalone')->whereNumber('attempt')
        ->middleware('throttle:12,1,specialized-submit')->name('attempts.submit');
    Route::post('/attempts/{attempt}/feedback', 'feedback')->whereNumber('attempt')
        ->middleware('throttle:90,1,specialized-feedback')->name('attempts.feedback');
    Route::post('/attempts/{attempt}/email', 'saveSpecializedEmail')->whereNumber('attempt')
        ->middleware('throttle:8,1,specialized-email')->name('attempts.email');
    Route::post('/attempts/{attempt}/claim', 'claimSpecialized')->whereNumber('attempt')
        ->middleware(['auth', 'throttle:12,1,specialized-claim'])->name('attempts.claim');
    Route::get('/{exam}', 'specialized')->name('show');
    Route::post('/{exam}/start', 'startSpecialized')->middleware('throttle:12,1,specialized-start')->name('start');
});
Route::get('/exams/{exam}', [AssessmentAccessController::class, 'show'])->where('exam', '[1-9][0-9]{5}-[a-z0-9][a-z0-9-]*')->defaults('kind', 'exam')->name('public.exams.show');
Route::get('/quizzes/{exam}', [AssessmentAccessController::class, 'show'])->where('exam', '[1-9][0-9]{5}-[a-z0-9][a-z0-9-]*')->defaults('kind', 'quiz')->name('public.quizzes.show');
Route::get('/recommendations', [LearningHubController::class,'recommendations'])->middleware('cache.headers:private;no_store')->name('learning.recommendations');
Route::get('/leaderboard', [LearningHubController::class,'leaderboard'])->name('learning.leaderboard');
Route::get('/course-watch', [LearningHubController::class,'watch'])->name('learning.watch');
Route::get('/upload-studio', [LearningHubController::class,'studio'])->name('learning.studio');
Route::get('/authors', [PublicAuthorController::class, 'index'])->name('authors.index');
Route::get('/authors/{profile}', [PublicAuthorController::class, 'show'])->name('authors.show');
// Guest assessment routes are deliberately separate from authenticated account routes.
Route::middleware('guest')->prefix('guest-assessments')->name('guest-assessments.')->group(function (): void {
    Route::post('/{exam}/start', [GuestAssessmentController::class, 'start'])
        ->middleware('throttle:6,1,guest-assessment-start')->block(10, 10)->name('start');
    Route::get('/attempts/{attempt}', [GuestAssessmentController::class, 'show'])
        ->middleware('throttle:60,1,guest-assessment-show')->whereNumber('attempt')->name('show');
    Route::post('/attempts/{attempt}', [GuestAssessmentController::class, 'submit'])
        ->middleware('throttle:6,1,guest-assessment-submit')->block(10, 10)->whereNumber('attempt')->name('submit');
    Route::post('/attempts/{attempt}/feedback', [GuestAssessmentController::class, 'feedback'])
        ->middleware('throttle:90,1,guest-assessment-feedback')->whereNumber('attempt')->name('feedback');
    Route::get('/attempts/{attempt}/audio/{media}', [GuestAssessmentController::class, 'audio'])
        ->middleware('throttle:120,1,guest-assessment-audio')->whereNumber('attempt')->whereNumber('media')->name('audio');
});
Route::get('/editor-media/{media}', [EditorMediaController::class,'show'])->name('editor-media.show');
Route::get('/help-center', [PublicHelpController::class,'index'])->name('help.index');
Route::get('/help-center/{kind}/{entry}', [PublicHelpController::class,'show'])->name('help.show');
Route::get('/verify-certificate', CertificateVerificationController::class)
    ->middleware('throttle:30,1,certificate-verification')->name('certificates.verify');
Route::get('/articles', [PublicArticleController::class, 'index'])->middleware('cache.headers:private;no_store')->name('articles.index');
Route::get('/articles/{article}', [PublicArticleController::class, 'show'])->name('articles.show');
Route::get('/categories', [CatalogController::class, 'index'])->name('categories.index');
Route::get('/categories/{category}', [CatalogController::class, 'show'])->name('categories.show');
Route::get('/cefr', [CefrController::class, 'index'])->name('cefr.index');
Route::get('/pages/{slug}', [PublicDocumentController::class, 'page'])->name('pages.show');
Route::get('/policies', [PublicDocumentController::class, 'policies'])->name('policies.index');
Route::get('/policies/{slug}', [PublicDocumentController::class, 'policy'])->name('policies.show');
Route::get('/information/placement', [\App\Http\Controllers\PlacementController::class, 'index'])->name('placement.index');
Route::get('/information/placement/{track}', [\App\Http\Controllers\PlacementController::class, 'show'])->name('placement.show');
Route::get('/information/{page}', [InformationController::class, 'show'])->name('information.show');
Route::post('/contact', [PublicContactController::class, 'store'])
    ->middleware('throttle:5,1')->name('contact.store');
Route::post('/language', [LocaleController::class, 'update'])->name('language.update');

Route::view('/social-sign-in/data-deletion', 'auth.social-data-deletion')->name('social.data-deletion');

Route::get('/sign-in/google/callback', [GoogleSignInController::class, 'callback'])
    ->middleware('throttle:20,1')->block(35, 10)->name('social.google.callback');
Route::get('/sign-in/{provider}/callback', [SocialAuthController::class, 'callback'])
    ->whereIn('provider', ['facebook', 'github', 'linkedin'])->middleware('throttle:20,1')
    ->block(35, 10)->name('social.provider.callback');

Route::middleware('guest')->group(function (): void {
    Route::get('/sign-in/google', [GoogleSignInController::class, 'start'])->middleware('throttle:10,1')->name('social.google.start');
    Route::get('/sign-in/google/register', [GoogleSignInController::class, 'registration'])->name('social.google.registration');
    Route::post('/sign-in/google/register', [GoogleSignInController::class, 'finishRegistration'])->middleware('throttle:5,1')->name('social.google.register');
    Route::prefix('/sign-in/{provider}')->where(['provider' => 'facebook|github|linkedin'])->group(function (): void {
        Route::get('/', [SocialAuthController::class, 'start'])->middleware('throttle:10,1')->name('social.provider.start');
        Route::get('/register', [SocialAuthController::class, 'registration'])->name('social.provider.registration');
        Route::post('/register', [SocialAuthController::class, 'finishRegistration'])
            ->middleware('throttle:5,1')->block(15, 10)->name('social.provider.register');
        Route::get('/confirm-email', [SocialAuthController::class, 'confirmRegistrationEmail'])
            ->middleware(['signed:relative', 'throttle:10,1'])->block(10, 10)->name('social.provider.confirm-email');
    });
    Route::get('/security/challenge', [AccountSecurityController::class, 'challenge'])->name('security.challenge');
    Route::post('/security/challenge', [AccountSecurityController::class, 'finishChallenge'])
        ->middleware('throttle:10,1')->block(10, 10)->name('security.challenge.finish');
    Route::get('/passkeys/login/options', [PasskeyLoginController::class, 'index'])
        ->middleware('throttle:10,1')->block(10, 10)->name('passkey.login-options');
    Route::post('/passkeys/login', [AccountPasskeyController::class, 'store'])
        ->middleware('throttle:10,1')->block(10, 10)->name('passkey.login');
    Route::get('/login', [SessionController::class, 'loginForm'])->name('login');
    Route::post('/login', [SessionController::class, 'login'])->name('login.store');
    Route::get('/register', [SessionController::class, 'registerForm'])->name('register');
    Route::post('/register', [SessionController::class, 'register'])->middleware('throttle:5,1')->name('register.store');
});

// Password reset links are token-protected, throttled, and never disclose whether
// an email address exists. SMTP delivery is disabled in the initial log-only install.
Route::middleware('guest')->group(function (): void {
    Route::get('/invite/{token}', [UserInvitationController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('invitations.show');
    Route::post('/invite/{token}', [UserInvitationController::class, 'accept'])
        ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:8,1')->name('invitations.accept');
    Route::get('/forgot-password', [PasswordRecoveryController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordRecoveryController::class, 'sendLink'])
        ->middleware('throttle:3,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordRecoveryController::class, 'resetForm'])
        ->name('password.reset');
    Route::post('/reset-password', [PasswordRecoveryController::class, 'reset'])
        ->middleware('throttle:5,1')->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/account-preview/stop', [AdminUserActionsController::class, 'stop'])->name('account-preview.stop');
    Route::get('/security/methods', [AccountSecurityController::class, 'methods'])->name('security.methods');
    Route::get('/security/confirm-password', [AccountSecurityController::class, 'passwordForm'])->name('password.confirm');
    Route::post('/security/confirm-password', [AccountSecurityController::class, 'confirmPassword'])
        ->middleware('throttle:5,1')->name('security.password.confirm');

    Route::middleware(['password.confirm', 'throttle:10,1'])->group(function (): void {
        Route::post('/security/two-factor', [AccountSecurityController::class, 'enable'])->name('security.factor.enable');
        Route::post('/security/two-factor/confirm', [AccountSecurityController::class, 'confirm'])->name('security.factor.confirm');
        Route::post('/security/two-factor/recovery-codes', [AccountSecurityController::class, 'regenerate'])->name('security.factor.recovery');
        Route::delete('/security/two-factor', [AccountSecurityController::class, 'disable'])->name('security.factor.disable');
        Route::get('/user/passkeys/options', [PasskeyRegistrationController::class, 'index'])->block(10, 10)->name('passkey.registration-options');
        Route::post('/user/passkeys', [PasskeyRegistrationController::class, 'store'])->block(10, 10)->name('passkey.store');
        Route::delete('/user/passkeys/{passkey}', [PasskeyRegistrationController::class, 'destroy'])->name('passkey.destroy');
        Route::post('/security/google', [GoogleSignInController::class, 'connect'])->name('social.google.connect');
        Route::delete('/security/google', [GoogleSignInController::class, 'disconnect'])->name('social.google.disconnect');
        Route::get('/security/social-accounts/confirm', fn () => to_route('security.methods'))->name('social.accounts.confirm');
        Route::post('/security/social-accounts/{provider}', [SocialAuthController::class, 'connect'])
            ->whereIn('provider', ['facebook', 'github', 'linkedin'])->name('social.provider.connect');
        Route::delete('/security/social-accounts/{provider}', [SocialAuthController::class, 'disconnect'])
            ->whereIn('provider', ['facebook', 'github', 'linkedin'])->name('social.provider.disconnect');
    });

    Route::get('/account-avatar', [ProfileController::class, 'avatar'])->name('workspace.avatar');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('workspace.notifications');
    Route::get('/notifications/unread', [NotificationController::class, 'unread'])
        ->middleware('throttle:30,1,unread-notifications')->name('workspace.notifications.unread');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('workspace.notifications.read-all');
    Route::post('/notifications/{id}/open', [NotificationController::class, 'open'])->whereUuid('id')->name('workspace.notifications.open');

    Route::post('/editor-media', [EditorMediaController::class,'store'])
        ->middleware('throttle:12,1')->name('editor-media.store');
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:3,1')->name('verification.send');

    Route::prefix('support')->name('support.')->group(function (): void {
        Route::get('/tickets', [SupportTicketController::class,'index'])->name('tickets.index');
        Route::get('/tickets/create', [SupportTicketController::class,'create'])->name('tickets.create');
        Route::post('/tickets', [SupportTicketController::class,'store'])->middleware('throttle:6,1')->name('tickets.store');
        Route::post('/chat/start', [SupportTicketController::class,'startChat'])->middleware('throttle:5,1')->name('chat.start');
        Route::get('/tickets/{ticket}', [SupportTicketController::class,'show'])->name('tickets.show');
        Route::patch('/tickets/{ticket}', [SupportTicketController::class,'update'])->name('tickets.update');
        Route::delete('/tickets/{ticket}', [SupportTicketController::class,'destroy'])->name('tickets.destroy');
        Route::get('/tickets/{ticket}/messages', [SupportTicketController::class,'messages'])->middleware('throttle:120,1')->name('messages.index');
        Route::post('/tickets/{ticket}/messages', [SupportTicketController::class,'reply'])->middleware('throttle:30,1')->name('messages.store');
    });

    Route::get('/assessment-attempts/{attempt}/recording/{question}', [StudentExaminationController::class, 'recording'])
        ->whereNumber('question')->name('assessments.recording');

    Route::get('/certificates/{certificate:code}', [\App\Http\Controllers\Workspace\CertificateController::class, 'show'])->name('certificates.show');
    Route::get('/certificates/{certificate:code}/background', [\App\Http\Controllers\Workspace\CertificateController::class, 'issuedBackground'])->name('certificates.background');

    Route::post('/logout', [SessionController::class, 'logout'])->name('logout');

    Route::middleware('role:admin')->prefix('dashboard')->name('admin.')->group(function (): void {
        require __DIR__.'/admin-openai.php';
        require __DIR__.'/admin-social-media.php';
        Route::prefix('system-settings')->name('system-settings.')->controller(AdminSystemSettingsController::class)->group(function (): void {
            Route::get('/player', [\App\Http\Controllers\Workspace\AdminPlayerSettingsController::class, 'edit'])->name('player.edit');
            Route::patch('/player', [\App\Http\Controllers\Workspace\AdminPlayerSettingsController::class, 'update'])->name('player.update');
            Route::patch('/player/promo', [\App\Http\Controllers\Workspace\AdminPromoPlayerController::class, 'update'])->name('player.promo.update');
            Route::get('/player/promo/media/{media}', [\App\Http\Controllers\Workspace\AdminPromoPlayerController::class, 'media'])
                ->whereUuid('media')->name('player.promo.media');
            Route::get('/branding', [AdminBrandingController::class, 'edit'])->name('branding');
            Route::put('/branding', [AdminBrandingController::class, 'update'])->name('branding.update');
            Route::get('/security', 'security')->name('security');
            Route::get('/social-auth', [AdminSocialAuthController::class, 'index'])->name('social-auth');
            Route::get('/social-auth/confirm', [AdminSocialAuthController::class, 'confirmStatus'])
                ->middleware('password.confirm')->name('social-auth.confirm');
            Route::prefix('/social-auth/{provider}')->where(['provider' => 'google|facebook|github|linkedin'])
                ->middleware(['password.confirm', 'throttle:10,1'])->group(function (): void {
                    Route::get('/configure', [AdminSocialAuthController::class, 'configure'])->name('social-auth.configure');
                    Route::put('/', [AdminSocialAuthController::class, 'save'])->name('social-auth.save');
                    Route::patch('/status', [AdminSocialAuthController::class, 'status'])->name('social-auth.status');
                    Route::post('/test', [SocialAuthController::class, 'test'])->name('social-auth.test');
                });
            Route::get('/smtp', [AdminSmtpController::class, 'edit'])->name('smtp');
            Route::get('/smtp/configure', [AdminSmtpController::class, 'configure'])
                ->middleware('password.confirm')->name('smtp.configure');
            Route::put('/smtp', [AdminSmtpController::class, 'update'])
                ->middleware(['password.confirm', 'throttle:6,1'])->name('smtp.update');
            Route::delete('/smtp', [AdminSmtpController::class, 'reset'])
                ->middleware(['password.confirm', 'throttle:6,1'])->name('smtp.reset');
            Route::post('/smtp/test', [AdminSmtpController::class, 'test'])
                ->middleware(['password.confirm', 'throttle:3,1'])->name('smtp.test');
            Route::get('/email-templates', [\App\Http\Controllers\Workspace\AdminEmailTemplateController::class, 'edit'])->name('email-templates');
            Route::post('/email-templates/save', [\App\Http\Controllers\Workspace\AdminEmailTemplateController::class, 'save'])
                ->middleware(['password.confirm', 'throttle:10,1'])->name('email-templates.save');
            Route::post('/email-templates/preview', [\App\Http\Controllers\Workspace\AdminEmailTemplateController::class, 'preview'])
                ->middleware('throttle:30,1')->name('email-templates.preview');
            Route::post('/email-templates/reset', [\App\Http\Controllers\Workspace\AdminEmailTemplateController::class, 'reset'])
                ->middleware(['password.confirm', 'throttle:6,1'])->name('email-templates.reset');
            Route::post('/email-templates/settings', [\App\Http\Controllers\Workspace\AdminEmailTemplateController::class, 'settings'])
                ->middleware(['password.confirm', 'throttle:10,1'])->name('email-templates.settings');
            Route::post('/email-templates/test', [\App\Http\Controllers\Workspace\AdminEmailTemplateController::class, 'test'])
                ->middleware(['password.confirm', 'throttle:3,1'])->name('email-templates.test');
            Route::get('/cloud-storage', 'cloudStorage')->name('cloud-storage');
            Route::get('/cloud-storage/configure', 'configureCloudStorage')
                ->middleware('password.confirm')->name('cloud-storage.configure');
            Route::patch('/cloud-storage/configure', 'saveCloudStorage')
                ->middleware(['password.confirm', 'throttle:6,1'])->name('cloud-storage.save');
            Route::post('/cloud-storage/probe', 'probeCloudStorage')
                ->middleware('throttle:3,1')->name('cloud-storage.probe');
            Route::post('/cloud-storage/transfer', 'transferCloudStorage')
                ->middleware(['password.confirm', 'throttle:5,1'])->name('cloud-storage.transfer');
        });
        Route::get('/', [WorkspaceController::class, 'admin'])->name('overview');
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::patch('/profile/password', [ProfileController::class, 'password'])->middleware('throttle:5,1')->name('profile.password');
        foreach (['exams' => 'exams', 'quiz-manager' => 'quizzes-manager'] as $path => $name) {
            Route::get("/$path", [AdminExaminationController::class, 'index'])->name("$name.index");
            Route::get("/$path/create", [AdminExaminationController::class, 'create'])->name("$name.create");
            Route::post("/$path", [AdminExaminationController::class, 'save'])->name("$name.store");
            Route::get("/$path/{exam}/edit", [AdminExaminationController::class, 'edit'])->name("$name.edit");
            Route::patch("/$path/{exam}", [AdminExaminationController::class, 'save'])->name("$name.update");
            Route::patch("/$path/{exam}/status", [AdminLearningRecordController::class, 'assessmentStatus'])->name("$name.status");
            Route::delete("/$path/{exam}", [AdminLearningRecordController::class, 'deleteAssessment'])->name("$name.destroy");
            Route::get("/$path/{exam}/preview", [AdminLearningRecordController::class, 'assessmentPreview'])->name("$name.preview");
            Route::get("/$path/{exam}/assign", [AdminLearningRecordController::class, 'assessmentUsers'])->name("$name.users");
            Route::post("/$path/{exam}/assign", [AdminLearningRecordController::class, 'assignAssessment'])->name("$name.assign");
        }
        Route::patch('/assessment-access/{access}', [AssessmentAccessController::class, 'review'])->name('assessment-access.review');
        Route::patch('/assessment-attempts/{attempt}/grade', [AdminExaminationController::class, 'grade'])->name('assessment-attempts.grade');
        Route::delete('/exam-types/{id}', [AdminExaminationController::class, 'deleteExamType'])
            ->whereNumber('id')->name('exam-types.destroy');
        foreach (['exam-types', 'quiz-types', 'certificate-types'] as $type) {
            Route::get("/$type", [\App\Http\Controllers\Workspace\AdminExaminationController::class, 'types'])->defaults('kind', $type)->name("$type.index");
            Route::post("/$type", [\App\Http\Controllers\Workspace\AdminExaminationController::class, 'saveType'])->defaults('kind', $type)->name("$type.store");
            Route::patch("/$type/{id}", [\App\Http\Controllers\Workspace\AdminExaminationController::class, 'updateType'])->whereNumber('id')->defaults('kind', $type)->name("$type.update");
        }
        Route::get('/certificate-templates', [\App\Http\Controllers\Workspace\CertificateController::class, 'templates'])->name('certificate-templates.index');
        Route::get('/certificate-templates/create', [\App\Http\Controllers\Workspace\CertificateController::class, 'builder'])->name('certificate-templates.create');
        Route::post('/certificate-templates', [\App\Http\Controllers\Workspace\CertificateController::class, 'save'])->name('certificate-templates.store');
        Route::get('/certificate-templates/{template}/edit', [\App\Http\Controllers\Workspace\CertificateController::class, 'builder'])->name('certificate-templates.edit');
        Route::get('/certificate-templates/{template}/background', [\App\Http\Controllers\Workspace\CertificateController::class, 'templateBackground'])->name('certificate-templates.background');
        Route::patch('/certificate-templates/{template}', [\App\Http\Controllers\Workspace\CertificateController::class, 'save'])->name('certificate-templates.update');
        Route::get('/certificates', [\App\Http\Controllers\Workspace\CertificateController::class, 'index'])->name('certificates.index');
        Route::post('/enrollments/{enrollment}/certificates', [\App\Http\Controllers\Workspace\CertificateController::class, 'issue'])->name('certificates.issue');
        Route::patch('/certificates/{certificate}/revoke', [\App\Http\Controllers\Workspace\CertificateController::class, 'revoke'])->name('certificates.revoke');
        Route::get('/media-library', [EditorMediaController::class, 'index'])->name('media-library.index');
        Route::post('/media-library', [EditorMediaController::class, 'uploadToLibrary'])
            ->middleware('throttle:12,1')->name('media-library.store');
        Route::patch('/media-library/{media}', [EditorMediaController::class, 'updateLibrary'])
            ->middleware('throttle:12,1')->name('media-library.update');
        Route::delete('/media-library/{media}', [EditorMediaController::class, 'destroyLibrary'])
            ->name('media-library.destroy');
        Route::get('/policy-history/{entry}', [AdminEditorialController::class, 'policyHistory'])
            ->name('policy-history.index');
        Route::get('/policy-history/{entry}/{revision}', [AdminEditorialController::class, 'policyRevision'])
            ->name('policy-history.show');
        Route::get('/users', [AdminRecordsController::class, 'users'])->name('users.index');
        Route::get('/users/create', [AdminUserController::class, 'create'])->name('users.create');
        Route::get('/users/{user}/actions/{action}', [AdminUserActionsController::class, 'confirm'])
            ->where('user', '[1-9][0-9]{7}')->whereIn('action', ['verify', 'delete', 'sign-in-as'])->name('users.actions');
        Route::patch('/users/{user}/verify', [AdminUserActionsController::class, 'verify'])
            ->where('user', '[1-9][0-9]{7}')->middleware('throttle:15,1')->name('users.verify');
        Route::patch('/users/{user}/status', [AdminUserActionsController::class, 'status'])
            ->where('user', '[1-9][0-9]{7}')->middleware('throttle:15,1')->name('users.status');
        Route::delete('/users/{user}', [AdminUserActionsController::class, 'destroy'])
            ->where('user', '[1-9][0-9]{7}')->middleware('throttle:8,1')->name('users.destroy');
        Route::post('/users/{user}/sign-in-as', [AdminUserActionsController::class, 'signInAs'])
            ->where('user', '[1-9][0-9]{7}')->middleware('throttle:5,1')->name('users.sign-in-as');
        Route::post('/users/{user}/invitation/resend', [AdminUserInvitationController::class, 'resend'])
            ->where('user', '[1-9][0-9]{7}')->middleware('throttle:5,1')->name('users.invitation.resend');
        Route::post('/users/{user}/invitation/revoke', [AdminUserInvitationController::class, 'revoke'])
            ->where('user', '[1-9][0-9]{7}')->middleware('throttle:15,1')->name('users.invitation.revoke');
        Route::post('/users', [AdminUserController::class, 'store'])->middleware('throttle:15,1')->name('users.store');
        Route::get('/users/{user}/access', [AdminUserController::class, 'editAccess'])
            ->where('user', '[1-9][0-9]{7}')->name('users.access.edit');
        Route::patch('/users/{user}/access', [AdminUserController::class, 'updateAccess'])
            ->where('user', '[1-9][0-9]{7}')->middleware('throttle:15,1')->name('users.access.update');
        Route::get('/users/{user}', [AdminRecordsController::class, 'user'])->where('user', '[1-9][0-9]{7}')->name('users.show');
        Route::get('/support/{kind}', [SupportTicketController::class,'adminIndex'])->name('support.index');
        Route::patch('/support/{kind}/{ticket}', [SupportTicketController::class,'adminUpdate'])->name('support.update');
        Route::delete('/support/{kind}/{ticket}', [SupportTicketController::class,'adminDestroy'])->name('support.destroy');
        Route::get('/contact-inquiries', [AdminContactInquiryController::class, 'index'])->name('contact-inquiries.index');
        Route::patch('/contact-inquiries/{inquiry}', [AdminContactInquiryController::class, 'update'])
            ->middleware('throttle:30,1')->name('contact-inquiries.update');
        Route::delete('/contact-inquiries/{inquiry}', [AdminContactInquiryController::class, 'destroy'])->name('contact-inquiries.destroy');
        Route::get('/courses', [AdminCourseController::class, 'index'])->name('courses.index');
        Route::patch('/courses/{course}/status', [AdminLearningRecordController::class, 'courseStatus'])->name('courses.status');
        Route::delete('/courses/{course}', [AdminLearningRecordController::class, 'deleteCourse'])->name('courses.destroy');
        Route::get('/courses/{course}/preview', [AdminLearningRecordController::class, 'coursePreview'])->name('courses.preview');
        Route::get('/courses/{course}/assign', [AdminLearningRecordController::class, 'courseUsers'])->name('courses.users');
        Route::post('/courses/{course}/assign', [AdminLearningRecordController::class, 'assignCourse'])->name('courses.assign');
        Route::get('/instructors', [AdminInstructorController::class, 'index'])->name('instructors.index');
        Route::get('/public-profiles', [AdminPublicProfileController::class, 'index'])->name('public-profiles.index');
        Route::post('/public-profiles/{profile}/review', [AdminPublicProfileController::class, 'review'])
            ->middleware('throttle:12,1')->name('public-profiles.review');
        Route::post('/instructors/assign', [AdminInstructorController::class, 'assign'])
            ->middleware('throttle:10,1')->name('instructors.assign');
        Route::patch('/instructors/{assignment}/revoke', [AdminInstructorController::class, 'revoke'])
            ->name('instructors.revoke');
        Route::get('/academic/gradebook', [AdminAcademicController::class, 'gradebook'])->name('academic.gradebook');
        Route::get('/academic/evidence', [AdminAcademicController::class, 'evidence'])->name('academic.evidence');
        Route::post('/academic/evidence/enrollments/{enrollment}', [AdminAcademicController::class, 'request'])
            ->middleware('throttle:10,1')->name('academic.request');
        Route::post('/academic/evidence/reviews/{review}', [AdminAcademicController::class, 'review'])
            ->name('academic.review');
        Route::get('/homework/reviews', [AdminHomeworkReviewController::class, 'index'])->name('homework.reviews');
        Route::post('/homework/reviews/{assignment}', [AdminHomeworkReviewController::class, 'review'])
            ->name('homework.review');
        Route::get('/practice-quizzes', [AdminQuizController::class, 'index'])->name('quizzes.index');
        Route::get('/learning-report', [AdminLearningReportController::class, 'index'])->name('learning.report');

        Route::prefix('course-builder')->name('course-builder.')->group(function (): void {
            Route::get('/create', [AdminCourseController::class, 'create'])->name('create');
            Route::post('/', [AdminCourseController::class, 'store'])->name('store');
            Route::get('/{course}/edit', [AdminCourseController::class, 'edit'])->name('edit');
            Route::patch('/{course}', [AdminCourseController::class, 'update'])->name('update');
            Route::patch('/{course}/media', [AdminCourseController::class, 'media'])->name('media');
            Route::post('/{course}/submit', [AdminCourseController::class, 'submit'])->name('submit');
            Route::get('/{course}/resources', [AdminCourseResourceController::class, 'index'])->name('resources');
            Route::post('/{course}/resources', [AdminCourseResourceController::class, 'store'])->middleware('throttle:15,1')->name('resources.store');
            Route::patch('/{course}/resources/{resource}', [AdminCourseResourceController::class, 'update'])->middleware('throttle:15,1')->name('resources.update');
            Route::get('/{course}/resources/{resource}', [AdminCourseResourceController::class, 'download'])->name('resources.download');
            Route::delete('/{course}/resources/{resource}', [AdminCourseResourceController::class, 'destroy'])->name('resources.destroy');
            Route::get('/{course}/history', [AdminCurriculumHistoryController::class, 'index'])->name('history.index');
            Route::post('/{course}/modules/{module}/duplicate', [AdminCurriculumController::class, 'duplicateModule'])->name('modules.duplicate');
            Route::post('/{course}/modules/{module}/lessons/{lesson}/duplicate', [AdminCurriculumController::class, 'duplicateLesson'])->name('lessons.duplicate');
            Route::post('/{course}/revise', [AdminCourseRevisionController::class, 'store'])
                ->middleware('throttle:3,1')->name('revise');

            Route::post('/{course}/quizzes', [AdminQuizController::class, 'store'])->name('quizzes.store');
            Route::get('/{course}/quizzes/{quiz}/edit', [AdminQuizController::class, 'edit'])->name('quizzes.edit');
            Route::patch('/{course}/quizzes/{quiz}', [AdminQuizController::class, 'update'])->name('quizzes.update');
            Route::delete('/{course}/quizzes/{quiz}', [AdminQuizController::class, 'destroy'])->name('quizzes.destroy');
            Route::post('/{course}/quizzes/{quiz}/questions', [AdminQuizController::class, 'storeQuestion'])->name('quizzes.questions.store');
            Route::patch('/{course}/quizzes/{quiz}/questions/{question}', [AdminQuizController::class, 'updateQuestion'])->name('quizzes.questions.update');
            Route::delete('/{course}/quizzes/{quiz}/questions/{question}', [AdminQuizController::class, 'destroyQuestion'])->name('quizzes.questions.destroy');

            Route::post('/{course}/modules', [AdminCurriculumController::class, 'storeModule'])->name('modules.store');
            Route::patch('/{course}/module-order', [AdminCurriculumController::class, 'reorderModules'])->name('modules.reorder');
            Route::patch('/{course}/modules/{module}/lesson-order', [AdminCurriculumController::class, 'reorderLessons'])->name('lessons.reorder');
            Route::patch('/{course}/modules/{module}', [AdminCurriculumController::class, 'updateModule'])->name('modules.update');
            Route::delete('/{course}/modules/{module}', [AdminCurriculumController::class, 'destroyModule'])->name('modules.destroy');
            Route::post('/{course}/modules/{module}/lessons', [AdminCurriculumController::class, 'storeLesson'])->name('lessons.store');
            Route::patch('/{course}/modules/{module}/lessons/{lesson}', [AdminCurriculumController::class, 'updateLesson'])->name('lessons.update');
            Route::delete('/{course}/modules/{module}/lessons/{lesson}', [AdminCurriculumController::class, 'destroyLesson'])->name('lessons.destroy');
        });

        Route::prefix('appearance')->name('appearance.')->group(function (): void {
            Route::get('/home-hero-media', [\App\Http\Controllers\Workspace\AdminHomeHeroMediaController::class, 'index'])->name('home-hero-media.index');
            Route::post('/home-hero-media', [\App\Http\Controllers\Workspace\AdminHomeHeroMediaController::class, 'update'])->middleware('throttle:12,1')->name('home-hero-media.update');
            Route::get('/website-skins', [\App\Http\Controllers\Workspace\AdminWebsiteSkinController::class, 'index'])->name('website-skins.index');
            Route::post('/website-skins', [\App\Http\Controllers\Workspace\AdminWebsiteSkinController::class, 'update'])->middleware('throttle:15,1')->name('website-skins.update');
            Route::get('/website-skins/preview/{skin}', [\App\Http\Controllers\Workspace\AdminWebsiteSkinController::class, 'preview'])->name('website-skins.preview');
            Route::post('/website-skins/periods', [\App\Http\Controllers\Workspace\AdminWebsiteSkinController::class, 'addPeriod'])->middleware('throttle:15,1')->name('website-skins.periods.add');
            Route::post('/website-skins/periods/remove', [\App\Http\Controllers\Workspace\AdminWebsiteSkinController::class, 'removePeriod'])->middleware('throttle:15,1')->name('website-skins.periods.remove');
            Route::get('/', [AdminAppearanceController::class, 'index'])->name('index');
            Route::get('/home/campaign-builder', [\App\Http\Controllers\Workspace\HomepageCampaignManagerController::class, 'edit'])->name('campaign.edit');
            Route::post('/home/campaign-builder', [\App\Http\Controllers\Workspace\HomepageCampaignManagerController::class, 'save'])->name('campaign.save');
            Route::post('/home/campaign-builder/items/{campaign}/status', [\App\Http\Controllers\Workspace\HomepageCampaignManagerController::class, 'status'])->name('campaign-manager.status');

            Route::post('/home/campaign-builder/media', [\App\Http\Controllers\Workspace\CampaignStudioController::class, 'media'])->middleware('throttle:20,1')->name('campaign.media');
            Route::post('/home/campaign-builder/cover', [\App\Http\Controllers\Workspace\CampaignCoverController::class, 'save'])->middleware('throttle:10,1')->name('campaign.cover.save');
            Route::get('/home/preview/{layout}', [CatalogController::class, 'homePreview'])->name('home-preview');
            Route::post('/home/activate-layout', [AdminAppearanceController::class, 'activateHomeLayout'])
                ->middleware('throttle:15,1')->name('home-layout.activate');
            Route::get('/{section}', [AdminAppearanceController::class, 'edit'])->name('edit');
            Route::post('/{section}', [AdminAppearanceController::class, 'store'])->name('store');
            Route::post('/revisions/{revision}/submit', [AdminAppearanceController::class, 'submit'])->name('submit');
        });

        Route::get('/reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
        Route::post('/reviews/courses/approve-selected', [AdminReviewController::class, 'approveCourses'])->name('reviews.courses.approve-selected');
        Route::post('/reviews/courses/{course}', [AdminReviewController::class, 'course'])->name('reviews.course');
        Route::post('/reviews/appearance/{revision}', [AdminReviewController::class, 'appearance'])->name('reviews.appearance');
        Route::post('/reviews/enrollments/{enrollment}', [AdminReviewController::class, 'enrollment'])->name('reviews.enrollment');
        Route::get('/cefr', [AdminRecordsController::class, 'cefr'])->name('cefr.index');
        Route::get('/categories', [AdminCategoryController::class, 'index'])->name('categories.index');
        Route::get('/categories/create', [AdminCategoryController::class, 'create'])->name('categories.create');
        Route::post('/categories', [AdminCategoryController::class, 'store'])->name('categories.store');
        Route::get('/categories/{category}/edit', [AdminCategoryController::class, 'edit'])->name('categories.edit');
        Route::patch('/categories/{category}', [AdminCategoryController::class, 'update'])->name('categories.update');
        Route::prefix('editorial/{kind}')->name('editorial.')->group(function (): void {
            Route::get('/reviews', [AdminEditorialReviewController::class, 'index'])->name('reviews');
            Route::post('/reviews/{entry}', [AdminEditorialReviewController::class, 'review'])->name('review');
            Route::post('/{entry}/submit', [AdminEditorialReviewController::class, 'submit'])->name('submit');
            Route::get('/', [AdminEditorialController::class, 'index'])->name('index');
            Route::get('/create', [AdminEditorialController::class, 'create'])->name('create');
            Route::get('/slug', [AdminEditorialController::class, 'slug'])->name('slug');
            Route::post('/', [AdminEditorialController::class, 'store'])->name('store');
            Route::get('/{entry}/edit', [AdminEditorialController::class, 'edit'])->name('edit');
            Route::get('/{entry}/preview', [AdminEditorialController::class, 'preview'])->name('preview');
            Route::patch('/{entry}', [AdminEditorialController::class, 'update'])->name('update');
            Route::delete('/{entry}', [AdminEditorialController::class, 'destroy'])->name('destroy');
        });
        Route::prefix('post-terms/{kind}')->name('post-terms.')->group(function (): void {
            Route::get('/', [AdminPostTermController::class,'index'])->name('index');
            Route::get('/create', [AdminPostTermController::class,'create'])->name('create');
            Route::post('/', [AdminPostTermController::class,'store'])->name('store');
            Route::get('/{term}/edit', [AdminPostTermController::class,'edit'])->name('edit');
            Route::patch('/{term}', [AdminPostTermController::class,'update'])->name('update');
            Route::delete('/{term}', [AdminPostTermController::class,'destroy'])->name('destroy');
        });
        Route::get('/manage/{section}/{item}', [WorkspaceController::class, 'module'])->name('module');
    });

    Route::middleware('role:student')->prefix('account')->name('account.')->group(function (): void {
        Route::get('/', [WorkspaceController::class, 'student'])->name('overview');
        Route::get('/public-profile', [PublicProfileController::class, 'edit'])->name('public-profile.edit');
        Route::post('/public-profile', [PublicProfileController::class, 'save'])
            ->middleware('throttle:12,1')->name('public-profile.save');
        Route::post('/public-profile/submit', [PublicProfileController::class, 'submit'])
            ->middleware('throttle:6,1')->name('public-profile.submit');
        Route::post('/public-profile/withdraw', [PublicProfileController::class, 'withdraw'])
            ->middleware('throttle:6,1')->name('public-profile.withdraw');
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::patch('/profile/password', [ProfileController::class, 'password'])->middleware('throttle:5,1')->name('profile.password');
        Route::get('/categories', [StudentResourcesController::class, 'categories'])->name('categories');
        Route::get('/cefr', [StudentResourcesController::class, 'cefr'])->name('cefr');
        Route::get('/help', [StudentResourcesController::class, 'help'])->name('help');
        Route::get('/courses', [StudentEnrollmentController::class, 'catalog'])->name('courses.index');
        Route::get('/enrollments', [StudentEnrollmentController::class, 'index'])->name('enrollments.index');
        Route::get('/saved-courses', [StudentSavedCourseController::class, 'index'])->name('saved-courses.index');
        Route::post('/saved-courses/{course}', [StudentSavedCourseController::class, 'store'])
            ->middleware('throttle:20,1')->name('saved-courses.store');
        Route::delete('/saved-courses/{course}', [StudentSavedCourseController::class, 'destroy'])
            ->middleware('throttle:20,1')->name('saved-courses.destroy');
        Route::post('/courses/{course}/enroll', [StudentEnrollmentController::class, 'store'])->middleware('throttle:10,1')->name('enrollments.store');
        Route::delete('/enrollments/{enrollment}', [StudentEnrollmentController::class, 'cancel'])->name('enrollments.cancel');
        Route::get('/assessments', [AssessmentAccessController::class, 'assigned'])->name('assessments.index');
        Route::post('/assessments/{exam}/start', [StudentExaminationController::class, 'startStandalone'])
            ->middleware('throttle:12,1,assessment-start')->name('assessment-attempts.start');
        Route::post('/assessments/{exam}/access', [AssessmentAccessController::class, 'requestAccess'])
            ->middleware('throttle:12,1,assessment-access')->name('assessment-access.request');
        Route::get('/assessment-attempts/{attempt}', [StudentExaminationController::class, 'showStandalone'])->name('assessment-attempts.show');
        Route::post('/assessment-attempts/{attempt}', [StudentExaminationController::class, 'submitStandalone'])
            ->middleware('throttle:12,1,assessment-submit')->name('assessment-attempts.submit');
        Route::post('/assessment-attempts/{attempt}/feedback', [StudentExaminationController::class, 'feedback'])
            ->middleware('throttle:90,1,assessment-feedback')->name('assessment-attempts.feedback');
        Route::post('/enrollments/{enrollment}/exam-attempts/{attempt}/feedback', [StudentExaminationController::class, 'courseFeedback'])
            ->middleware('throttle:90,1')->name('exam-attempts.feedback');
        Route::post('/enrollments/{enrollment}/exams/{exam}', [\App\Http\Controllers\Workspace\StudentExaminationController::class, 'start'])
            ->middleware('throttle:12,1')->name('exam-attempts.start');
        Route::get('/enrollments/{enrollment}/exam-attempts/{attempt}', [\App\Http\Controllers\Workspace\StudentExaminationController::class, 'show'])->name('exam-attempts.show');
        Route::post('/enrollments/{enrollment}/exam-attempts/{attempt}', [\App\Http\Controllers\Workspace\StudentExaminationController::class, 'submit'])
            ->middleware('throttle:12,1')->name('exam-attempts.submit');
        Route::get('/enrollments/{enrollment}', [StudentEnrollmentController::class, 'show'])->name('enrollments.show');
        Route::get('/enrollments/{enrollment}/resources', [StudentCourseResourceController::class, 'index'])->name('enrollments.resources');
        Route::get('/enrollments/{enrollment}/resources/{resource}', [StudentCourseResourceController::class, 'download'])->name('enrollments.resources.download');
        Route::get('/notes', [StudentNoteController::class, 'index'])->name('notes.index');
        Route::post('/enrollments/{enrollment}/lessons/{lesson}/notes', [StudentNoteController::class, 'store'])
            ->middleware('throttle:20,1')->name('notes.store');
        Route::patch('/notes/{note}', [StudentNoteController::class, 'update'])
            ->middleware('throttle:20,1')->name('notes.update');
        Route::delete('/notes/{note}', [StudentNoteController::class, 'destroy'])->name('notes.destroy');
        Route::get('/planner', [StudentPlannerController::class, 'index'])->name('planner.index');
        Route::post('/planner/goals', [StudentPlannerController::class, 'storeGoal'])->middleware('throttle:20,1')->name('planner.goals.store');
        Route::patch('/planner/goals/{goal}', [StudentPlannerController::class, 'updateGoal'])->middleware('throttle:20,1')->name('planner.goals.update');
        Route::delete('/planner/goals/{goal}', [StudentPlannerController::class, 'destroyGoal'])->name('planner.goals.destroy');
        Route::post('/planner/goals/{goal}/tasks', [StudentPlannerController::class, 'storeTask'])->middleware('throttle:30,1')->name('planner.tasks.store');
        Route::patch('/planner/tasks/{task}', [StudentPlannerController::class, 'toggleTask'])->name('planner.tasks.toggle');
        Route::delete('/planner/tasks/{task}', [StudentPlannerController::class, 'destroyTask'])->name('planner.tasks.destroy');
        Route::post('/planner/sessions', [StudentPlannerController::class, 'storeSession'])->middleware('throttle:20,1')->name('planner.sessions.store');
        Route::delete('/planner/sessions/{session}', [StudentPlannerController::class, 'destroySession'])->name('planner.sessions.destroy');
        Route::get('/progress', [StudentProgressController::class, 'index'])->name('progress.index');
        Route::get('/certificates', [\App\Http\Controllers\Workspace\CertificateController::class, 'mine'])->name('certificates.index');
        Route::post('/enrollments/{enrollment}/certificate', [\App\Http\Controllers\Workspace\CertificateController::class, 'claimCourse'])
            ->middleware('throttle:12,1')->name('certificates.claim-course');
        Route::post('/assessment-attempts/{attempt}/certificate', [\App\Http\Controllers\Workspace\CertificateController::class, 'claimAssessment'])
            ->middleware('throttle:12,1')->name('certificates.claim-assessment');
        Route::post('/practice-attempts/{practiceAttempt}/certificate', [\App\Http\Controllers\Workspace\CertificateController::class, 'claimPractice'])
            ->middleware('throttle:12,1')->name('certificates.claim-practice');
        Route::get('/enrollments/{enrollment}/watch/{lesson}', [LearningHubController::class, 'lesson'])
            ->name('lessons.watch');
        Route::post('/enrollments/{enrollment}/watch/{lesson}/comments', [LessonConversationController::class, 'comment'])
            ->middleware('throttle:20,1,lesson-comments')->name('lessons.comment');
        Route::post('/enrollments/{enrollment}/watch/{lesson}/comments/{comment}/reaction', [LessonConversationController::class, 'react'])
            ->middleware('throttle:60,1,lesson-reactions')->name('lessons.react');
        Route::post('/enrollments/{enrollment}/watch/{lesson}/support', [LessonConversationController::class, 'send'])
            ->middleware('throttle:20,1,lesson-support')->name('lessons.support');
        Route::post('/enrollments/{enrollment}/lessons/{lesson}/quiz', [StudentLessonQuizController::class, 'store'])
            ->middleware('throttle:20,1')->name('lessons.quiz');
        Route::get('/homework', [StudentHomeworkController::class, 'index'])->name('homework.index');
        Route::get('/homework/submissions', [StudentHomeworkController::class, 'submissions'])->name('homework.submissions');
        Route::get('/homework/{assignment}', [StudentHomeworkController::class, 'show'])->name('homework.show');
        Route::post('/homework/{assignment}/submit', [StudentHomeworkController::class, 'submit'])
            ->middleware('throttle:6,1')->name('homework.submit');
        Route::get('/homework/submissions/{submission}/review', [StudentHomeworkController::class, 'result'])
            ->name('homework.result');
        Route::post('/enrollments/{enrollment}/lessons/{lesson}/progress', [StudentProgressController::class, 'update'])
            ->middleware('throttle:30,1')->name('progress.update');
        Route::get('/practice', [StudentPracticeController::class, 'index'])->name('practice.index');
        Route::get('/practice/history', [StudentPracticeController::class, 'history'])->name('practice.history');
        Route::get('/enrollments/{enrollment}/quizzes/{quiz}', [StudentPracticeController::class, 'show'])->name('practice.show');
        Route::post('/enrollments/{enrollment}/quizzes/{quiz}/attempts', [StudentPracticeController::class, 'store'])
            ->middleware('throttle:6,1')->name('practice.store');
        Route::get('/enrollments/{enrollment}/quizzes/{quiz}/attempts/{attempt}', [StudentPracticeController::class, 'result'])
            ->name('practice.result');
        Route::get('/manage/{section}/{item}', [WorkspaceController::class, 'module'])->name('module');
    });

    Route::middleware('role:instructor')->prefix('instructor')->name('instructor.')->group(function (): void {
        Route::get('/', [WorkspaceController::class, 'instructor'])->name('overview');
        Route::get('/public-profile', [PublicProfileController::class, 'edit'])->name('public-profile.edit');
        Route::post('/public-profile', [PublicProfileController::class, 'save'])
            ->middleware('throttle:12,1')->name('public-profile.save');
        Route::post('/public-profile/submit', [PublicProfileController::class, 'submit'])
            ->middleware('throttle:6,1')->name('public-profile.submit');
        Route::post('/public-profile/withdraw', [PublicProfileController::class, 'withdraw'])
            ->middleware('throttle:6,1')->name('public-profile.withdraw');
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::patch('/profile/password', [ProfileController::class, 'password'])
            ->middleware('throttle:5,1')->name('profile.password');
        Route::get('/courses', [InstructorTeachingController::class, 'index'])->name('courses.index');
        Route::get('/courses/{course}', [InstructorTeachingController::class, 'show'])->name('courses.show');
        Route::get('/courses/{course}/support', [CourseSupportSettingsController::class, 'edit'])->name('courses.support.edit');
        Route::patch('/courses/{course}/support', [CourseSupportSettingsController::class, 'update'])
            ->middleware('throttle:12,1,course-support-settings')->name('courses.support.update');
        Route::get('/insights', [InstructorInsightsController::class, 'index'])->name('insights.index');
        Route::get('/feedback-templates', [InstructorFeedbackTemplateController::class, 'index'])->name('feedback-templates.index');
        Route::post('/feedback-templates', [InstructorFeedbackTemplateController::class, 'store'])
            ->middleware('throttle:12,1')->name('feedback-templates.store');
        Route::patch('/feedback-templates/{template}', [InstructorFeedbackTemplateController::class, 'update'])
            ->middleware('throttle:12,1')->name('feedback-templates.update');
        Route::delete('/feedback-templates/{template}', [InstructorFeedbackTemplateController::class, 'destroy'])
            ->name('feedback-templates.destroy');
        Route::get('/assignments', [InstructorHomeworkController::class, 'index'])->name('homework.index');
        Route::post('/courses/{course}/assignments', [InstructorHomeworkController::class, 'store'])->name('homework.store');
        Route::get('/assignments/{assignment}/edit', [InstructorHomeworkController::class, 'edit'])->name('homework.edit');
        Route::patch('/assignments/{assignment}', [InstructorHomeworkController::class, 'update'])->name('homework.update');
        Route::post('/assignments/{assignment}/submit', [InstructorHomeworkController::class, 'submit'])
            ->name('homework.submit');
        Route::get('/submissions', [InstructorGradingController::class, 'index'])->name('grading.index');
        Route::get('/submissions/{submission}', [InstructorGradingController::class, 'show'])->name('grading.show');
        Route::post('/submissions/{submission}/review', [InstructorGradingController::class, 'review'])
            ->middleware('throttle:30,1')->name('grading.review');
        Route::get('/guidance', [InstructorTeachingController::class, 'guidance'])->name('guidance');
        Route::get('/lesson-support', [LessonConversationController::class, 'index'])->name('lesson-support.index');
        Route::get('/lesson-support/{enrollment}/{lesson}', [LessonConversationController::class, 'show'])->name('lesson-support.show');
        Route::post('/lesson-support/{enrollment}/{lesson}', [LessonConversationController::class, 'reply'])
            ->middleware('throttle:30,1,lesson-support-replies')->name('lesson-support.reply');
        Route::get('/manage/{section}/{item}', [WorkspaceController::class, 'module'])->name('module');
    });

    Route::middleware('role:developer')->prefix('developer')->name('developer.')->group(function (): void {
        Route::get('/', [WorkspaceController::class, 'developer'])->name('overview');
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::patch('/profile/password', [ProfileController::class, 'password'])->middleware('throttle:5,1')->name('profile.password');
        Route::get('/apis', [DeveloperController::class, 'apis'])->name('apis');
        Route::get('/usage', [DeveloperController::class, 'usage'])->name('usage');
        Route::get('/tokens', [DeveloperTokenController::class, 'index'])->name('tokens.index');
        Route::post('/tokens', [DeveloperTokenController::class, 'store'])->middleware('throttle:3,1')->name('tokens.store');
        Route::delete('/tokens/{token}', [DeveloperTokenController::class, 'destroy'])->middleware('throttle:10,1')->whereNumber('token')->name('tokens.destroy');
        Route::get('/manage/{section}/{item}', [WorkspaceController::class, 'module'])->name('module');
    });
});

Route::fallback(static fn () => abort(404));

Route::get('/campaign-media/{asset}', [\App\Http\Controllers\Workspace\CampaignStudioController::class, 'asset'])->where('asset','[a-f0-9]{64}\.(jpg|png|webp|mp4|webm)')->name('campaign.asset');

Route::post('/campaign-lessons/check', [\App\Http\Controllers\Workspace\CampaignStudioController::class, 'check'])->middleware('throttle:90,1')->name('campaign.check');
// Public Quiz and Exam endpoints, independent of the legacy singleton player.
Route::get('/home-campaigns/{campaign}/play', [\App\Http\Controllers\Workspace\HomepageCampaignManagerController::class, 'play'])->name('campaign-manager.play');
Route::post('/home-campaigns/{campaign}/check', [\App\Http\Controllers\Workspace\HomepageCampaignManagerController::class, 'check'])->middleware('throttle:60,1')->name('campaign-manager.check');
Route::get('/home-campaigns/{campaign}/cover', [\App\Http\Controllers\Workspace\HomepageCampaignManagerController::class, 'cover'])->name('campaign-manager.cover');

// LearnCambodia MCP Management — independent admin-only route, no remote access.
Route::middleware(['auth', 'role:admin'])
    ->prefix('dashboard/system-settings')->name('admin.system-settings.')
    ->group(function (): void {
        Route::get('/mcp', [\App\Http\Controllers\Workspace\AdminMcpManagementController::class, 'index'])
            ->name('mcp');

        Route::post('/mcp/sessions', [\App\Http\Controllers\Workspace\McpAdminSessionController::class, 'issue'])
            ->middleware(['password.confirm','throttle:5,1'])->name('mcp.sessions.issue');
        Route::post('/mcp/confirm-password', [\App\Http\Controllers\Workspace\McpAdminSessionController::class, 'confirmWebsitePassword'])
            ->middleware('throttle:5,1')->name('mcp.confirm-password');
        Route::delete('/mcp/sessions/{token}', [\App\Http\Controllers\Workspace\McpAdminSessionController::class, 'revoke'])
            ->whereNumber('token')->middleware('throttle:10,1')->name('mcp.sessions.revoke');
        Route::get('/mcp/approvals/{approval}', [\App\Http\Controllers\Workspace\McpBrowserApprovalController::class, 'show'])
            ->middleware('password.confirm')->name('mcp.approvals.show');
        Route::post('/mcp/approvals/{approval}', [\App\Http\Controllers\Workspace\McpBrowserApprovalController::class, 'decide'])
            ->middleware(['password.confirm','throttle:5,1'])->name('mcp.approvals.decide');

    });
