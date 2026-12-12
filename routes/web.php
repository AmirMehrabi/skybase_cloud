<?php

use App\Http\Controllers\AccessPointController;
use App\Http\Controllers\AcsController;
use App\Http\Controllers\Admin\SuperAdmin\TenantController as SuperAdminTenantController;
use App\Http\Controllers\Admin\Tenant\RoleController;
use App\Http\Controllers\Admin\Tenant\UserController;
use App\Http\Controllers\Admin\Tenant\UserGroupController;
use App\Http\Controllers\Auth\GovernmentSsoController;
use App\Http\Controllers\Auth\MultiFactorController;
use App\Http\Controllers\Auth\TenantLoginController;
use App\Http\Controllers\Auth\TenantRegistrationController;
use App\Http\Controllers\Billing\CreditController;
use App\Http\Controllers\Billing\DashboardController as BillingDashboardController;
use App\Http\Controllers\Billing\InvoiceActionsController;
use App\Http\Controllers\Billing\InvoiceController;
use App\Http\Controllers\Billing\PaymentController;
use App\Http\Controllers\Billing\ReportController;
use App\Http\Controllers\BrandingAssetController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPortal\Auth\LoginController as CustomerPortalLoginController;
use App\Http\Controllers\CustomerPortal\DashboardController as CustomerPortalDashboardController;
use App\Http\Controllers\CustomerPortal\InvoiceController as CustomerPortalInvoiceController;
use App\Http\Controllers\CustomerPortal\NotificationController as CustomerPortalNotificationController;
use App\Http\Controllers\CustomerPortal\ProfileController as CustomerPortalProfileController;
use App\Http\Controllers\CustomerPortal\SubscriptionController as CustomerPortalSubscriptionController;
use App\Http\Controllers\CustomerPortal\TicketController as CustomerPortalTicketController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemoRequestController;
use App\Http\Controllers\GolestanController;
use App\Http\Controllers\GolestanSyncController;
use App\Http\Controllers\GovernmentSsoSettingsController;
use App\Http\Controllers\ImportExportController;
use App\Http\Controllers\IpamController;
use App\Http\Controllers\NetworkController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\PagesController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicCoverageController;
use App\Http\Controllers\ReportController as GeneralReportController;
use App\Http\Controllers\ResourceSearchController;
use App\Http\Controllers\RouterController;
use App\Http\Controllers\RouterHotspotController;
use App\Http\Controllers\SbukErpSyncController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SiteCoverageController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SkybaseBillingController;
use App\Http\Controllers\SmsGatewayController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SubscriptionDnsQueriesController;
use App\Http\Controllers\SubscriptionIpdrController;
use App\Http\Controllers\SubscriptionUsageController;
use App\Http\Controllers\Support\TicketController as SupportTicketController;
use App\Http\Controllers\Support\TicketTeamController as SupportTicketTeamController;
use App\Http\Controllers\VpnUserController;
use App\Http\Controllers\WorkOrderController;
use App\Http\Middleware\EnsureAcsEnabled;
use App\Http\Middleware\EnsureGolestanEnabled;
use App\Http\Middleware\EnsureOwnerConsole;
use App\Http\Middleware\EnsureSaasBilling;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['guest:web,customer', 'throttle:20,1,government-sso'])->prefix('auth/usw')->name('government-sso.')->group(function (): void {
    Route::post('/{guard}/start', [GovernmentSsoController::class, 'start'])->whereIn('guard', ['web', 'customer'])->name('start')->block(90, 90);
    Route::get('/redirect', [GovernmentSsoController::class, 'entry'])->name('entry')->block(90, 90);
    Route::get('/callback', [GovernmentSsoController::class, 'callback'])->name('callback')->block(90, 90);
});

$customerPortalRoutes = function (): void {
    Route::middleware('guest:customer')->group(function (): void {
        Route::get('/login', [CustomerPortalLoginController::class, 'show'])->name('customer.login');
        Route::post('/login', [CustomerPortalLoginController::class, 'store'])->middleware('throttle:login')->name('customer.login.store');
    });

    Route::middleware(['auth:customer', 'initialize_tenancy', 'check_tenant_status', 'active_account', 'auth.session'])->name('customer.')->group(function (): void {
        Route::post('/logout', [CustomerPortalLoginController::class, 'destroy'])->name('logout');
        Route::get('/', CustomerPortalDashboardController::class)->name('dashboard');
        Route::get('/dashboard', CustomerPortalDashboardController::class)->name('dashboard.redirect');
        Route::get('/dashboard/usage', [CustomerPortalDashboardController::class, 'usage'])->name('dashboard.usage');
        Route::get('/subscriptions', [CustomerPortalSubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::get('/subscriptions/{subscription}', [CustomerPortalSubscriptionController::class, 'show'])->whereNumber('subscription')->name('subscriptions.show');
        Route::get('/subscriptions/{subscription}/pppoe-password/reset', [CustomerPortalSubscriptionController::class, 'showPppoePasswordForm'])->whereNumber('subscription')->name('subscriptions.pppoe-password.form');
        Route::post('/subscriptions/{subscription}/pppoe-password/reset', [CustomerPortalSubscriptionController::class, 'resetPppoePassword'])->whereNumber('subscription')->middleware('throttle:password-changes')->name('subscriptions.pppoe-password.reset');
        Route::get('/subscriptions/{subscription}/bandwidth/history', [CustomerPortalSubscriptionController::class, 'bandwidthHistory'])->whereNumber('subscription')->name('subscriptions.bandwidth.history');
        Route::get('/profile', [CustomerPortalProfileController::class, 'show'])->name('profile.show');
        Route::patch('/profile/password', [CustomerPortalProfileController::class, 'updatePassword'])->middleware('throttle:password-changes')->name('profile.password.update');
        Route::post('/invoices/{invoice}/pay', [PaymentGatewayController::class, 'checkout'])->middleware('throttle:10,1')->name('invoices.pay');
        Route::get('/payments/{reference}', [PaymentGatewayController::class, 'status'])->name('payments.status');
        Route::get('/invoices', [CustomerPortalInvoiceController::class, 'index'])->name('invoices.index');
        Route::get('/notifications', [CustomerPortalNotificationController::class, 'index'])->name('notifications.index');
        Route::patch('/notifications/read-all', [CustomerPortalNotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [CustomerPortalNotificationController::class, 'read'])->name('notifications.read');
        Route::delete('/notifications/{notification}', [CustomerPortalNotificationController::class, 'archive'])->name('notifications.archive');
        Route::prefix('support')->name('support.')->group(function (): void {
            Route::get('/', [CustomerPortalTicketController::class, 'index'])->name('index');
            Route::get('/create', [CustomerPortalTicketController::class, 'create'])->name('create');
            Route::post('/', [CustomerPortalTicketController::class, 'store'])->name('store');
            Route::get('/{ticket}', [CustomerPortalTicketController::class, 'show'])->name('show');
            Route::post('/{ticket}/reply', [CustomerPortalTicketController::class, 'reply'])->name('reply');
            Route::post('/{ticket}/close', [CustomerPortalTicketController::class, 'close'])->name('close');
            Route::get('/{ticket}/attachments/{attachment}', [CustomerPortalTicketController::class, 'download'])->name('attachments.download');
        });
    });
};

if (filled(config('app.customer_portal_domain'))) {
    Route::domain(config('app.customer_portal_domain'))->group($customerPortalRoutes);
} else {
    Route::prefix('customer-portal')->group($customerPortalRoutes);
}

// Landing page - redirect authenticated users to dashboard
Route::get('/', [PagesController::class, 'index'])->name('home');

// Pricing page
Route::get('/pricing', [PagesController::class, 'pricing'])->name('pricing');

// Features page
Route::view('/api-docs', 'api-docs')->name('api-docs');
Route::view('/api-docs/legacy', 'legacy-api-docs')->name('api-docs.legacy');

Route::get('/features', [PagesController::class, 'features'])->name('features');
Route::get('/guide', [PagesController::class, 'guide'])->name('guide');

// Search landing pages
Route::get('/wisp-management-software', [PagesController::class, 'wispManagementSoftware'])->name('seo.wisp-management-software');
Route::get('/wisp-crm', [PagesController::class, 'wispCrm'])->name('seo.wisp-crm');
Route::get('/mikrotik-isp-software', [PagesController::class, 'mikrotikIspSoftware'])->name('seo.mikrotik-isp-software');

Route::get('/isp-crm', [PagesController::class, 'ispCrm'])->name('seo.isp-crm');
Route::get('/isp-billing-software', [PagesController::class, 'ispBillingSoftware'])->name('seo.isp-billing-software');
Route::get('/guides/choosing-isp-crm', [PagesController::class, 'choosingIspCrm'])->name('guides.choosing-isp-crm');
Route::get('/guides/isp-software-migration', [PagesController::class, 'ispSoftwareMigration'])->name('guides.isp-software-migration');
Route::get('/guides/mikrotik-billing', [PagesController::class, 'mikrotikBillingGuide'])->name('guides.mikrotik-billing');

// Search engine discovery
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// Comparison pages
Route::get('/alternatives/visp', [PagesController::class, 'vispAlternative'])->name('alternatives.visp');
Route::get('/alternatives/splynx', [PagesController::class, 'splynxAlternative'])->name('alternatives.splynx');
Route::get('/alternatives/sonar', [PagesController::class, 'sonarAlternative'])->name('alternatives.sonar');

Route::get('/alternatives/powercode', [PagesController::class, 'powercodeAlternative'])->name('alternatives.powercode');

// Changelog page
Route::get('/changelog', [PagesController::class, 'changelog'])->name('changelog');

// Government brochure
Route::get('/brochure/government-fa', [PagesController::class, 'governmentBrochure'])->name('brochures.government-fa');

// Contact page
Route::get('/contact', [PagesController::class, 'contact'])->name('contact.show');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:contact-inquiries')->name('contact.store');
Route::post('/demo-requests', [DemoRequestController::class, 'store'])->middleware('throttle:public-forms')->name('demo-requests.store');

Route::get('/auth/email/verify', function (Request $request): View {
    return view('auth.verify-email');
})->middleware('auth')->name('verification.notice');

Route::get('/auth/email/verify/{id}/{hash}', function (EmailVerificationRequest $request): RedirectResponse {
    $request->fulfill();

    return redirect()->route('dashboard')->with('success', 'Your email is verified. Welcome to SkyBase Cloud.');
})->middleware(['auth', 'signed'])->name('verification.verify');

Route::post('/auth/email/verification-notification', function (Request $request): RedirectResponse {
    $request->user()->sendEmailVerificationNotification();

    return back()->with('success', 'A fresh verification link is on its way.');
})->middleware(['auth', 'throttle:6,1'])->name('verification.send');

Route::get('/storage/settings/{path}', [BrandingAssetController::class, 'settings'])->where('path', '.*')->name('branding.asset.storage');
Route::get('/branding-assets/{asset}', BrandingAssetController::class)->name('branding.asset');

// Authentication Routes (Guest only)
Route::middleware(['guest'])->prefix('auth')->name('auth.')->group(function () {
    Route::get('/register', [TenantRegistrationController::class, 'showRegistrationForm'])->name('register');
    Route::post('/register', [TenantRegistrationController::class, 'register'])->middleware('throttle:cloud-signups')->name('register.store');
    Route::get('/login', [TenantLoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [TenantLoginController::class, 'login'])->middleware('throttle:login')->name('login.store');
});

// Logout route (authenticated only)
Route::post('/auth/logout', [TenantLoginController::class, 'logout'])->name('auth.logout')->middleware('auth');

Route::middleware([EnsureGolestanEnabled::class, 'auth', 'email.verified', 'initialize_tenancy', 'check_tenant_status', 'active_account', 'auth.session', 'mfa'])->group(function (): void {
    Route::get('/admin/golestan', [GolestanController::class, 'index'])->name('golestan.index');
    Route::post('/admin/golestan', [GolestanController::class, 'search'])->middleware('throttle:10,1')->name('golestan.search');
    Route::post('/admin/golestan/sync/preview', [GolestanSyncController::class, 'preview'])->middleware('throttle:30,1')->name('golestan.sync.preview');
    Route::post('/admin/golestan/sync', [GolestanSyncController::class, 'start'])->middleware('throttle:10,1')->name('golestan.sync.start');
    Route::get('/admin/golestan/sync/{run}', [GolestanSyncController::class, 'status'])->whereNumber('run')->name('golestan.sync.status');
});

// Protected Routes (Require Authentication & Tenancy)
Route::middleware(['auth', 'email.verified', 'initialize_tenancy', 'check_tenant_status', 'active_account', 'auth.session', 'mfa', 'permission'])->group(function () {
    Route::prefix('admin/integrations/sbuk-erp')->name('integrations.sbuk-erp.')->controller(SbukErpSyncController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/fetch', 'fetch')->middleware('throttle:5,1')->name('fetch');
        Route::post('/preview', 'preview')->middleware('throttle:5,1')->name('preview');
        Route::post('/start', 'start')->middleware('throttle:3,1')->name('start');
        Route::get('/runs/{run}', 'status')->name('status');
    });

    Route::prefix('acs')->name('acs.')->middleware(EnsureAcsEnabled::class)->controller(AcsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::put('/settings', 'save')->name('save');
        Route::post('/test', 'test')->middleware('throttle:sensitive-actions')->name('test');
        Route::post('/sync', 'sync')->middleware('throttle:sensitive-actions')->name('sync');
        Route::get('/devices/{device}', 'show')->name('show');
        Route::get('/devices/{device}/activity', 'activity')->name('activity');
        Route::post('/devices/{device}/profile', 'profile')->name('profile');
        Route::post('/devices/{device}/provision', 'provision')->middleware('throttle:sensitive-actions')->name('provision');
        Route::put('/devices/{device}/assignment', 'assign')->name('assign');
        Route::post('/devices/{device}/actions', 'action')->middleware('throttle:sensitive-actions')->name('action');
    });

    Route::prefix('campaigns')->name('campaigns.')->group(function (): void {
        Route::get('/', [CampaignController::class, 'index'])->name('index');
        Route::get('/create', [CampaignController::class, 'create'])->name('create');
        Route::post('/', [CampaignController::class, 'store'])->name('store');
        Route::get('/templates', [CommunicationController::class, 'index'])->name('templates');
        Route::get('/deliveries', [CommunicationController::class, 'deliveries'])->name('deliveries');
        Route::get('/{campaign}', [CampaignController::class, 'show'])->name('show');
        Route::get('/{campaign}/edit', [CampaignController::class, 'edit'])->name('edit');
        Route::put('/{campaign}', [CampaignController::class, 'update'])->name('update');
        Route::post('/{campaign}/action', [CampaignController::class, 'action'])->name('action');
    });
    Route::prefix('communications')->name('communications.')->group(function (): void {
        Route::get('/', [CommunicationController::class, 'index'])->name('index');
        Route::get('/create', [CommunicationController::class, 'create'])->name('create');
        Route::post('/', [CommunicationController::class, 'store'])->name('store');
        Route::get('/deliveries', [CommunicationController::class, 'deliveries'])->name('deliveries');
        Route::post('/deliveries/{delivery}/retry', [CommunicationController::class, 'retry'])->name('retry');
        Route::get('/incidents', [CommunicationController::class, 'incidents'])->name('incidents');
        Route::put('/policy', [CommunicationController::class, 'policy'])->name('policy');
        Route::post('/incidents/{incident}/action', [CommunicationController::class, 'incidentAction'])->name('incident-action');
        Route::get('/templates/{template}/edit', [CommunicationController::class, 'edit'])->name('edit');
        Route::put('/templates/{template}', [CommunicationController::class, 'update'])->name('update');
        Route::post('/templates/{template}/test', [CommunicationController::class, 'test'])->name('test');
    });

    // Dashboard
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/search/resources', ResourceSearchController::class)->name('search.resources');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'archive'])->name('notifications.archive');

    // Profile
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'changePassword'])->middleware('throttle:password-changes')->name('profile.password');

    // Tenant User Management
    Route::prefix('settings/users')->name('admin.tenant.users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{user}', [UserController::class, 'show'])->name('show');
        Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
        Route::put('/{user}', [UserController::class, 'update'])->name('update');
        Route::patch('/{user}/notifications', [UserController::class, 'updateNotifications'])->name('notifications.update');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('settings/roles')->name('admin.tenant.roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::get('/create', [RoleController::class, 'create'])->name('create');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::get('/{role}', [RoleController::class, 'show'])->name('show');
        Route::get('/{role}/edit', [RoleController::class, 'edit'])->name('edit');
        Route::put('/{role}', [RoleController::class, 'update'])->name('update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('settings/user-groups')->name('admin.tenant.user-groups.')->group(function () {
        Route::get('/', [UserGroupController::class, 'index'])->name('index');
        Route::get('/create', [UserGroupController::class, 'create'])->name('create');
        Route::post('/', [UserGroupController::class, 'store'])->name('store');
        Route::get('/{user_group}', [UserGroupController::class, 'show'])->name('show');
        Route::get('/{user_group}/edit', [UserGroupController::class, 'edit'])->name('edit');
        Route::put('/{user_group}', [UserGroupController::class, 'update'])->name('update');
        Route::delete('/{user_group}', [UserGroupController::class, 'destroy'])->name('destroy');
    });

    // Settings Routes
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingController::class, 'index'])->name('index');
        Route::put('/payment-gateway', [PaymentGatewayController::class, 'update'])->name('update.payment-gateway');
        Route::put('/general', [SettingController::class, 'updateGeneral'])->name('update.general');
        Route::put('/branding', [SettingController::class, 'updateBranding'])->name('update.branding');
        Route::put('/billing-tax', [SettingController::class, 'updateBillingTax'])->name('update.billing-tax');
        Route::put('/customer-portal', [SettingController::class, 'updateCustomerPortal'])->name('update.customer-portal');
        Route::get('/sms', [SmsGatewayController::class, 'index'])->name('sms');
        Route::put('/sms', [SmsGatewayController::class, 'update'])->name('update.sms');
        Route::post('/sms/test', [SmsGatewayController::class, 'test'])->middleware('throttle:sensitive-actions')->name('test.sms');
        Route::put('/email', [SettingController::class, 'updateEmail'])->name('update.email');
        Route::post('/email/test', [SettingController::class, 'testEmail'])->name('test.email');
        Route::put('/notifications', [SettingController::class, 'updateNotifications'])->name('update.notifications');
        Route::put('/ldap', [SettingController::class, 'updateLdap'])->name('update.ldap');
        Route::post('/ldap/test', [SettingController::class, 'testLdap'])->name('test.ldap');
        Route::put('/ldap/organizational-units/discover', [SettingController::class, 'discoverLdapOrganizationalUnits'])->name('discover.ldap-organizational-units');
        Route::post('/ldap/preview', [SettingController::class, 'previewLdap'])->name('preview.ldap');
        Route::post('/ldap/sync', [SettingController::class, 'syncLdap'])->name('sync.ldap');
        Route::match(['post', 'delete'], '/assets/{asset}', [SettingController::class, 'deleteAsset'])->name('delete.asset');
        Route::get('/government-sso', [GovernmentSsoSettingsController::class, 'show'])->name('government-sso');
        Route::put('/government-sso', [GovernmentSsoSettingsController::class, 'update'])->name('update.government-sso');
        Route::post('/government-sso/identity', [GovernmentSsoSettingsController::class, 'identity'])->name('government-sso.identity');
        Route::get('/{section}', [SettingController::class, 'section'])->whereIn('section', ['general', 'branding', 'billing', 'payment-gateway', 'customer-portal', 'email', 'notifications', 'ldap'])->name('section');
    });

    Route::prefix('support')->name('support.')->group(function () {
        Route::get('/tickets', [SupportTicketController::class, 'index'])->name('tickets.index');
        Route::get('/tickets/create', [SupportTicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [SupportTicketController::class, 'store'])->name('tickets.store');
        Route::get('/tickets/{ticket}', [SupportTicketController::class, 'show'])->name('tickets.show');
        Route::post('/tickets/{ticket}/reply', [SupportTicketController::class, 'reply'])->name('tickets.reply');
        Route::patch('/tickets/{ticket}/status', [SupportTicketController::class, 'updateStatus'])->name('tickets.status');
        Route::patch('/tickets/{ticket}/priority', [SupportTicketController::class, 'updatePriority'])->name('tickets.priority');
        Route::patch('/tickets/{ticket}/assign', [SupportTicketController::class, 'assign'])->name('tickets.assign');
        Route::patch('/tickets/{ticket}/team', [SupportTicketController::class, 'moveTeam'])->name('tickets.team');
        Route::get('/tickets/{ticket}/attachments/{attachment}', [SupportTicketController::class, 'download'])->name('tickets.attachments.download');
        Route::post('/tickets/view-scope', [SupportTicketController::class, 'updateViewScope'])->name('tickets.view-scope');

        Route::get('/teams', [SupportTicketTeamController::class, 'index'])->name('teams.index');
        Route::get('/teams/create', [SupportTicketTeamController::class, 'create'])->name('teams.create');
        Route::post('/teams', [SupportTicketTeamController::class, 'store'])->name('teams.store');
        Route::get('/teams/{team}/edit', [SupportTicketTeamController::class, 'edit'])->name('teams.edit');
        Route::put('/teams/{team}', [SupportTicketTeamController::class, 'update'])->name('teams.update');
        Route::delete('/teams/{team}', [SupportTicketTeamController::class, 'destroy'])->name('teams.destroy');
    });

    Route::prefix('work-orders')->name('work-orders.')->group(function () {
        Route::get('/', [WorkOrderController::class, 'index'])->name('index');
        Route::get('/create', [WorkOrderController::class, 'create'])->name('create');
        Route::post('/', [WorkOrderController::class, 'store'])->name('store');
        Route::get('/{work_order}', [WorkOrderController::class, 'show'])->name('show');
        Route::get('/{work_order}/edit', [WorkOrderController::class, 'edit'])->name('edit');
        Route::put('/{work_order}', [WorkOrderController::class, 'update'])->name('update');
        Route::delete('/{work_order}', [WorkOrderController::class, 'destroy'])->name('destroy');
        Route::patch('/{work_order}/assign', [WorkOrderController::class, 'assign'])->name('assign');
        Route::post('/{work_order}/schedule', [WorkOrderController::class, 'schedule'])->name('schedule');
        Route::patch('/{work_order}/transition', [WorkOrderController::class, 'transition'])->name('transition');
        Route::patch('/{work_order}/tasks/{task}', [WorkOrderController::class, 'updateTask'])->name('tasks.update');
        Route::post('/{work_order}/notes', [WorkOrderController::class, 'storeNote'])->name('notes.store');
        Route::post('/{work_order}/materials', [WorkOrderController::class, 'storeMaterial'])->name('materials.store');
        Route::post('/{work_order}/attachments', [WorkOrderController::class, 'storeAttachment'])->name('attachments.store');
        Route::get('/{work_order}/attachments/{attachment}', [WorkOrderController::class, 'downloadAttachment'])->name('attachments.download');
        Route::post('/{work_order}/provision', [WorkOrderController::class, 'provision'])->name('provision');
    });

    // Customer Management Routes
    Route::prefix('organizations')->name('organizations.')->group(function () {
        Route::get('/', [OrganizationController::class, 'index'])->name('index');
        Route::get('/data', [OrganizationController::class, 'data'])->name('data');
        Route::get('/stats', [OrganizationController::class, 'stats'])->name('stats');
        Route::get('/create', [OrganizationController::class, 'create'])->name('create');
        Route::post('/', [OrganizationController::class, 'store'])->name('store');
        Route::get('/{organization}', [OrganizationController::class, 'show'])->name('show');
        Route::get('/{organization}/edit', [OrganizationController::class, 'edit'])->name('edit');
        Route::put('/{organization}', [OrganizationController::class, 'update'])->name('update');
        Route::delete('/{organization}', [OrganizationController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('customers')->name('customers.')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::get('/data', [CustomerController::class, 'data'])->name('data');
        Route::get('/filter-options', [CustomerController::class, 'filterOptions'])->name('filter-options');
        Route::get('/stats', [CustomerController::class, 'stats'])->name('stats');
        Route::post('/bulk-delete', [CustomerController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::get('/create', [CustomerController::class, 'create'])->name('create');
        Route::post('/', [CustomerController::class, 'store'])->name('store');
        Route::get('/{customer}', [CustomerController::class, 'show'])->name('show');
        Route::get('/{customer}/edit', [CustomerController::class, 'edit'])->name('edit');
        Route::put('/{customer}', [CustomerController::class, 'update'])->name('update');
        Route::patch('/{customer}/notifications', [CustomerController::class, 'updateNotifications'])->name('notifications.update');
        Route::post('/{customer}/notes', [CustomerController::class, 'storeNote'])->name('notes.store');
        Route::delete('/{customer}', [CustomerController::class, 'destroy'])->name('destroy');
        Route::patch('/{customer}/billing', [CustomerController::class, 'updateBilling'])->name('billing.update');
        Route::post('/{customer}/suspend', [CustomerController::class, 'suspend'])->name('suspend');
        Route::post('/{customer}/activate', [CustomerController::class, 'activate'])->name('activate');
    });

    // Subscription Management Routes
    Route::prefix('subscriptions')->name('subscriptions.')->group(function () {
        Route::get('/{subscription}/ipdr', SubscriptionIpdrController::class)->whereNumber('subscription')->name('ipdr');
        Route::get('/{subscription}/dns-queries', SubscriptionDnsQueriesController::class)->whereNumber('subscription')->name('dns-queries');
        Route::get('/', [SubscriptionController::class, 'index'])->name('index');
        Route::get('/data', [SubscriptionController::class, 'data'])->name('data');
        Route::get('/stats', [SubscriptionController::class, 'stats'])->name('stats');
        Route::get('/import-export-runs', [ImportExportController::class, 'subscriptionRuns'])->name('import-export-runs');
        Route::post('/export', [ImportExportController::class, 'exportSubscriptions'])->name('export');
        Route::post('/import', [ImportExportController::class, 'importSubscriptions'])->name('import');
        Route::post('/import-ip-addresses', [ImportExportController::class, 'importSubscriptionIpAdjustments'])->name('import-ip-addresses');
        Route::get('/check-pppoe-username', [SubscriptionController::class, 'checkPppoeUsername'])->name('check-pppoe-username');
        Route::post('/bulk-delete', [SubscriptionController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::get('/create', [SubscriptionController::class, 'create'])->name('create');
        Route::post('/', [SubscriptionController::class, 'store'])->name('store');
        Route::get('/{subscription}', [SubscriptionController::class, 'show'])->name('show');
        Route::get('/{subscription}/suggest-ip', [SubscriptionController::class, 'suggestIp'])->name('suggest-ip');
        Route::post('/{subscription}/ip-routes/sync', [SubscriptionController::class, 'syncIpRoutes'])->name('ip-routes.sync');
        Route::get('/{subscription}/bandwidth/live', [SubscriptionController::class, 'liveBandwidth'])->name('bandwidth.live');
        Route::get('/{subscription}/bandwidth/history', [SubscriptionController::class, 'bandwidthHistory'])->name('bandwidth.history');
        Route::get('/{subscription}/edit', [SubscriptionController::class, 'edit'])->name('edit');
        Route::put('/{subscription}', [SubscriptionController::class, 'update'])->name('update');
        Route::delete('/{subscription}', [SubscriptionController::class, 'destroy'])->name('destroy');
        Route::patch('/{subscription}/billing', [SubscriptionController::class, 'updateBilling'])->name('billing.update');
        Route::post('/{subscription}/suspend', [SubscriptionController::class, 'suspend'])->name('suspend');
        Route::post('/{subscription}/kill-session', [SubscriptionController::class, 'killSession'])->name('kill-session');
        Route::post('/{subscription}/activate', [SubscriptionController::class, 'activate'])->name('activate');
        Route::post('/{subscription}/credentials-sms', [SubscriptionController::class, 'sendCredentialsSms'])->middleware('throttle:sensitive-actions')->name('credentials-sms');
        Route::post('/{subscription}/credentials', [SubscriptionController::class, 'credentials'])->middleware('throttle:sensitive-actions')->name('credentials');
        Route::get('/{subscription}/renewal-preview', [SubscriptionController::class, 'renewalPreview'])->name('renewal-preview');
        Route::post('/{subscription}/renew', [SubscriptionController::class, 'renew'])->name('renew');
        Route::post('/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->name('cancel');
        Route::post('/{subscription}/generate-invoice', [SubscriptionController::class, 'generateInvoice'])->name('generate-invoice');
        Route::post('/{subscription}/usage/bonus', [SubscriptionUsageController::class, 'bonus'])->name('usage.bonus');
        Route::post('/{subscription}/usage/reset', [SubscriptionUsageController::class, 'reset'])->name('usage.reset');
        Route::post('/{subscription}/usage/exempt', [SubscriptionUsageController::class, 'exempt'])->name('usage.exempt');
    });

    // Plan Management Routes
    Route::prefix('plans')->name('plans.')->group(function () {
        Route::get('/', [PlanController::class, 'index'])->name('index');
        Route::get('/import-export-runs', [ImportExportController::class, 'planRuns'])->name('import-export-runs');
        Route::post('/export', [ImportExportController::class, 'exportPlans'])->name('export');
        Route::post('/import', [ImportExportController::class, 'importPlans'])->name('import');
        Route::get('/create', [PlanController::class, 'create'])->name('create');
        Route::post('/', [PlanController::class, 'store'])->name('store');
        Route::get('/{plan}', [PlanController::class, 'show'])->name('show');
        Route::get('/{plan}/edit', [PlanController::class, 'edit'])->name('edit');
        Route::put('/{plan}', [PlanController::class, 'update'])->name('update');
        Route::delete('/{plan}', [PlanController::class, 'destroy'])->name('destroy');
    });

    Route::get('/import-export/{module}/{run}', [ImportExportController::class, 'show'])->name('import-export.show');
    Route::get('/import-export/{module}/{run}/download', [ImportExportController::class, 'download'])->name('import-export.download');

    // Router Management Routes
    Route::get('/vpn-users/data', [VpnUserController::class, 'data'])->name('vpn-users.data');
    Route::get('/vpn-users/stats', [VpnUserController::class, 'stats'])->name('vpn-users.stats');
    Route::resource('vpn-users', VpnUserController::class);

    Route::prefix('routers')->name('routers.')->group(function () {
        Route::get('/', [RouterController::class, 'index'])->name('index');
        Route::get('/data', [RouterController::class, 'data'])->name('data');
        Route::get('/filter-options', [RouterController::class, 'filterOptions'])->name('filter-options');
        Route::get('/stats', [RouterController::class, 'stats'])->name('stats');
        Route::get('/create', [RouterController::class, 'create'])->name('create');
        Route::post('/', [RouterController::class, 'store'])->name('store');
        Route::get('/{router}', [RouterController::class, 'show'])->name('show');
        Route::get('/{router}/edit', [RouterController::class, 'edit'])->name('edit');
        Route::put('/{router}', [RouterController::class, 'update'])->name('update');
        Route::delete('/{router}', [RouterController::class, 'destroy'])->name('destroy');
        Route::post('/{router}/netflow/setup', [RouterController::class, 'setupNetflow'])->name('netflow.setup');
        Route::post('/{router}/netflow/test', [RouterController::class, 'testNetflow'])->name('netflow.test');
        Route::get('/{router}/netflow/data', [RouterController::class, 'netflowData'])->name('netflow.data');
        Route::get('/{router}/monitoring/data', [RouterController::class, 'monitoringData'])->name('monitoring.data');
        Route::get('/{router}/sessions', [RouterController::class, 'sessions'])->name('sessions');
        Route::get('/{router}/queues', [RouterController::class, 'queues'])->name('queues');
        Route::get('/{router}/hotspot', [RouterHotspotController::class, 'show'])->name('hotspot.show');
        Route::get('/{router}/hotspot/profiles', [RouterHotspotController::class, 'sync'])->name('hotspot.sync');
        Route::post('/{router}/hotspot/profiles', [RouterHotspotController::class, 'mutate'])->name('hotspot.mutate');
        Route::get('/{router}/profiles', [RouterController::class, 'profiles'])->name('profiles');
        Route::get('/{router}/interfaces', [RouterController::class, 'interfaces'])->name('interfaces');
        Route::get('/{router}/ip-pools', [RouterController::class, 'ipPools'])->name('ip-pools');
        Route::get('/{router}/logs', [RouterController::class, 'logs'])->name('logs');
    });

    // Access Point Management Routes
    Route::prefix('access-points')->name('access-points.')->group(function () {
        Route::get('/', [AccessPointController::class, 'index'])->name('index');
        Route::get('/data', [AccessPointController::class, 'data'])->name('data');
        Route::get('/filter-options', [AccessPointController::class, 'filterOptions'])->name('filter-options');
        Route::get('/stats', [AccessPointController::class, 'stats'])->name('stats');
        Route::get('/by-router/{router}', [AccessPointController::class, 'byRouter'])->name('by-router');
        Route::get('/create', [AccessPointController::class, 'create'])->name('create');
        Route::post('/', [AccessPointController::class, 'store'])->name('store');
        Route::get('/{access_point}', [AccessPointController::class, 'show'])->name('show');
        Route::get('/{access_point}/edit', [AccessPointController::class, 'edit'])->name('edit');
        Route::put('/{access_point}', [AccessPointController::class, 'update'])->name('update');
        Route::delete('/{access_point}', [AccessPointController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('sites')->name('sites.')->group(function () {
        Route::match(['put', 'delete'], '/public-sharing', [PublicCoverageController::class, 'sharing'])->name('sharing');
        Route::get('/{site}/coverage', [SiteCoverageController::class, 'index'])->name('coverage');
        Route::post('/{site}/coverage/{area?}', [SiteCoverageController::class, 'save'])->whereNumber('area')->name('coverage.save');
        Route::get('/', [SiteController::class, 'index'])->name('index');
        Route::get('/data', [SiteController::class, 'data'])->name('data');
        Route::get('/stats', [SiteController::class, 'stats'])->name('stats');
        Route::get('/map-data', [SiteController::class, 'mapData'])->name('map-data');
        Route::get('/create', [SiteController::class, 'create'])->name('create');
        Route::post('/', [SiteController::class, 'store'])->name('store');
        Route::get('/{site}', [SiteController::class, 'show'])->name('show');
        Route::get('/{site}/edit', [SiteController::class, 'edit'])->name('edit');
        Route::put('/{site}', [SiteController::class, 'update'])->name('update');
        Route::delete('/{site}', [SiteController::class, 'destroy'])->name('destroy');
    });

    // IP Address Management (IPAM) Routes
    Route::prefix('ipam')->name('ipam.')->group(function () {
        Route::get('/', [IpamController::class, 'dashboard'])->name('dashboard');
        Route::get('/check-ip', [IpamController::class, 'checkIp'])->name('check-ip');

        Route::prefix('pools')->name('pools.')->group(function () {
            Route::get('/', [IpamController::class, 'index'])->name('index');
            Route::get('/create', [IpamController::class, 'create'])->name('create');
            Route::post('/', [IpamController::class, 'store'])->name('store');
            Route::get('/{pool}', [IpamController::class, 'show'])->name('show');
            Route::patch('/{pool}/ip-addresses/{ipAddress}/release', [IpamController::class, 'releasePoolIpAddress'])->name('ip-addresses.release');
            Route::post('/{pool}/ip-addresses/{ipAddress}/assign', [IpamController::class, 'assignIpAddress'])->name('ip-addresses.assign');
            Route::patch('/{pool}/ip-addresses/{ipAddress}/status/{status}', [IpamController::class, 'updateIpAddressStatus'])->name('ip-addresses.status');
            Route::get('/{pool}/edit', [IpamController::class, 'edit'])->name('edit');
            Route::put('/{pool}', [IpamController::class, 'update'])->name('update');
            Route::delete('/{pool}', [IpamController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('ips')->name('ips.')->group(function () {
            Route::get('/', [IpamController::class, 'ipAddresses'])->name('index');
            Route::get('/{ip}', fn ($ip) => view('ipam.ips.show', compact('ip')))->name('show');
        });
    });

    // Billing Routes
    Route::prefix('billing')->name('billing.')->group(function () {
        Route::get('/dashboard', [BillingDashboardController::class, 'index'])->name('dashboard');

        Route::prefix('invoices')->name('invoices.')->group(function () {
            Route::get('/', [InvoiceController::class, 'index'])->name('index');
            Route::post('/generate-recurring', [InvoiceController::class, 'generateRecurring'])->name('generate-recurring');
            Route::get('/create', [InvoiceController::class, 'create'])->name('create');
            Route::get('/customer-options', [InvoiceController::class, 'customerOptions'])->name('customer-options');
            Route::post('/review', [InvoiceController::class, 'review'])->name('review');
            Route::post('/', [InvoiceController::class, 'store'])->name('store');
            Route::post('/{invoice}/payments', [PaymentController::class, 'storeForInvoice'])->name('payments.store');
            Route::get('/exports/csv', [InvoiceActionsController::class, 'csv'])->name('exports.csv');
            Route::post('/exports/{format}', [InvoiceActionsController::class, 'queueExport'])->whereIn('format', ['pdf', 'xlsx'])->name('exports.store');
            Route::get('/exports/{run}/download', [InvoiceActionsController::class, 'downloadExport'])->name('exports.download');
            Route::get('/{invoice}/pdf', [InvoiceActionsController::class, 'pdf'])->name('pdf');
            Route::get('/{invoice}/duplicate', [InvoiceActionsController::class, 'duplicate'])->name('duplicate');
            Route::post('/{invoice}/reminder', [InvoiceActionsController::class, 'reminder'])->name('reminder');
            Route::patch('/{invoice}/sent', [InvoiceActionsController::class, 'markSent'])->name('sent');
            Route::get('/{invoice}', [InvoiceController::class, 'show'])->name('show');
            Route::get('/{invoice}/edit', [InvoiceController::class, 'edit'])->name('edit');
            Route::patch('/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('cancel');
        });

        Route::prefix('payments')->name('payments.')->group(function () {
            Route::get('/', [PaymentController::class, 'index'])->name('index');
            Route::post('/', [PaymentController::class, 'store'])->name('store');
            Route::get('/{payment}', [PaymentController::class, 'show'])->name('show');
        });

        Route::get('/credits', [CreditController::class, 'index'])->name('credits');
        Route::post('/credits', [CreditController::class, 'store'])->name('credits.store');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports');
    });

    // Network Routes
    Route::prefix('network')->name('network.')->group(function () {
        Route::get('/data-usage', [NetworkController::class, 'dataUsage'])->name('data-usage');
        Route::get('/bandwidth', [NetworkController::class, 'bandwidth'])->name('bandwidth');
        Route::get('/bandwidth/data', [NetworkController::class, 'bandwidthData'])->name('bandwidth.data');
        Route::get('/monitoring', [NetworkController::class, 'monitoring'])->name('monitoring');
        Route::get('/monitoring/data', [NetworkController::class, 'monitoringData'])->name('monitoring.data');
        Route::get('/status', [NetworkController::class, 'status'])->name('status');
    });

    // Reports Routes
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/usage', [GeneralReportController::class, 'usage'])->name('usage');
        Route::get('/usage/export/csv', [GeneralReportController::class, 'usageCsv'])->name('usage.csv');
        Route::get('/usage/export/pdf', [GeneralReportController::class, 'usagePdf'])->name('usage.pdf');
        Route::get('/financial', [GeneralReportController::class, 'financial'])->name('financial');
        Route::get('/financial/export/csv', [GeneralReportController::class, 'financialCsv'])->name('financial.csv');
        Route::get('/financial/export/pdf', [GeneralReportController::class, 'financialPdf'])->name('financial.pdf');
    });
});

// Owner console uses central identity; tenant context is selected explicitly per operation.
Route::middleware(['auth', 'email.verified', 'active_account', 'auth.session', EnsureOwnerConsole::class])->domain(config('skybase_billing.console_host_enabled') ? config('skybase_billing.console_host') : null)->prefix('admin/super-admin')->name('admin.super-admin.')->group(function (): void {
    Route::get('/tenants', [SuperAdminTenantController::class, 'index'])->name('tenants.index');
    Route::post('/tenants/bulk-delete', [SuperAdminTenantController::class, 'bulkDestroy'])->name('tenants.bulk-destroy');
    Route::get('/tenants/{tenant}', [SuperAdminTenantController::class, 'show'])->name('tenants.show');
    Route::get('/tenants/{tenant}/edit', [SuperAdminTenantController::class, 'edit'])->name('tenants.edit');
    Route::put('/tenants/{tenant}', [SuperAdminTenantController::class, 'update'])->name('tenants.update');
    Route::post('/tenants/{tenant}/suspend', [SuperAdminTenantController::class, 'update'])->defaults('action', 'suspend')->name('tenants.suspend');
    Route::post('/tenants/{tenant}/activate', [SuperAdminTenantController::class, 'update'])->defaults('action', 'activate')->name('tenants.activate');
    Route::delete('/tenants/{tenant}', [SuperAdminTenantController::class, 'destroy'])->name('tenants.destroy');
});

Route::middleware(['auth', 'email.verified', 'initialize_tenancy', 'auth.session', 'mfa', EnsureSaasBilling::class])->prefix('account/skybase-billing')->name('skybase.billing.')->controller(SkybaseBillingController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/checkout', 'checkout')->middleware('throttle:10,1')->name('checkout');
    Route::post('/cancel', 'cancel')->name('cancel');
    Route::get('/payment/{authority}', 'payment')->name('payment');
    Route::post('/payment/{authority}', 'settle')->middleware('throttle:10,1')->name('settle');
});

Route::middleware(['auth:web', 'email.verified', 'active_account', 'auth.session'])->prefix('account/security')->name('mfa.')->group(function (): void {
    Route::get('/setup', [MultiFactorController::class, 'setup'])->name('setup');
    Route::post('/setup', [MultiFactorController::class, 'confirm'])->middleware('throttle:6,1')->name('confirm');
    Route::get('/challenge', [MultiFactorController::class, 'challenge'])->name('challenge');
    Route::post('/challenge', [MultiFactorController::class, 'verify'])->middleware('throttle:6,1')->name('verify');
});

Route::post('/payments/payfast/notify/{token}', [PaymentGatewayController::class, 'notify'])->withoutMiddleware([ValidateCsrfToken::class, PreventRequestForgery::class])->name('payfast.notify');
