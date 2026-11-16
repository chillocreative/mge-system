<?php

use App\Http\Controllers\Api\AssetUsageReportController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CalendarController;
use App\Http\Controllers\Api\CalendarEventController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\CompanyDocumentController;
use App\Http\Controllers\Api\ContractController;
use App\Http\Controllers\Api\CorrespondenceController;
use App\Http\Controllers\Api\CorrespondenceImportController;
use App\Http\Controllers\Api\CorrespondenceRegisterController;
use App\Http\Controllers\Api\CorrespondenceRfaSubtypeController;
use App\Http\Controllers\Api\CorrespondenceTypeController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\DesignationController;
use App\Http\Controllers\Api\DiscussionController;
use App\Http\Controllers\Api\DrawingController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\EnvironmentalController;
use App\Http\Controllers\Api\EnvironmentDocumentController;
use App\Http\Controllers\Api\EnvironmentProjectSettingController;
use App\Http\Controllers\Api\EnvironmentReportController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\HirarcController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\LeaveController;
use App\Http\Controllers\Api\LeavePolicyController;
use App\Http\Controllers\Api\MailSettingController;
use App\Http\Controllers\Api\MaintenanceController;
use App\Http\Controllers\Api\MasterPartyController;
use App\Http\Controllers\Api\MeetingController;
use App\Http\Controllers\Api\MemoController;
use App\Http\Controllers\Api\MilestoneController;
use App\Http\Controllers\Api\MonthlyReportAssetController;
use App\Http\Controllers\Api\MonthlyReportController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PartyCategoryController;
use App\Http\Controllers\Api\PayrollController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectDocumentController;
use App\Http\Controllers\Api\ProjectFinanceController;
use App\Http\Controllers\Api\ProjectInvoiceController;
use App\Http\Controllers\Api\ProjectPartyController;
use App\Http\Controllers\Api\ProjectReferenceController;
use App\Http\Controllers\Api\ProjectSiteController;
use App\Http\Controllers\Api\QcController;
use App\Http\Controllers\Api\ReportData\ContractParticularsController;
use App\Http\Controllers\Api\ReportData\DelayNoticeController;
use App\Http\Controllers\Api\ReportData\OrgChartController;
use App\Http\Controllers\Api\ReportData\ProgrammeVersionController;
use App\Http\Controllers\Api\ReportData\ProgressPeriodController;
use App\Http\Controllers\Api\ReportData\ProjectTestController;
use App\Http\Controllers\Api\ReportData\ReportImageController;
use App\Http\Controllers\Api\ReportData\ReportPartyController;
use App\Http\Controllers\Api\ReportData\ResourceCategoryController;
use App\Http\Controllers\Api\ReportData\ScheduleBaselineController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SafetyController;
use App\Http\Controllers\Api\SafetyStatisticsController;
use App\Http\Controllers\Api\SiteFormController;
use App\Http\Controllers\Api\SiteLogController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TrainingController;
use App\Http\Controllers\Api\UserAccessController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\WaterQualityController;
use App\Http\Controllers\Api\WorkPermitController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes (stateful session but no auth required)
|--------------------------------------------------------------------------
*/

// Public sign-in / sign-up entry points sit behind the Cloudflare Turnstile bot check.
Route::post('/login', [AuthController::class, 'login'])->middleware('turnstile');
Route::post('/register', [AuthController::class, 'register'])->middleware('turnstile');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware(['throttle:6,1', 'turnstile']);
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1');

/*
|--------------------------------------------------------------------------
| Token-based auth (native/mobile clients — e.g. Flutter)
|--------------------------------------------------------------------------
| The web SPA uses the cookie-based /login above. Native apps use these to
| obtain a Sanctum Bearer token, then call any /api/* route with
| `Authorization: Bearer <token>`.
*/
Route::post('/auth/login', [AuthController::class, 'tokenLogin'])->middleware(['throttle:6,1', 'turnstile']);
Route::post('/auth/register', [AuthController::class, 'register'])->middleware(['throttle:6,1', 'turnstile']);

// Health / version probe (connectivity + mobile force-update checks)
Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'data' => [
            'status' => 'ok',
            'app' => config('app.name'),
            'api_version' => 'v1',
            'time' => now()->toISOString(),
        ],
    ]);
});

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    // Auth — available to all authenticated users
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // Self-service profile management (any authenticated user, own account only)
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/profile/password', [ProfileController::class, 'updatePassword']);
    Route::get('/profile/avatar', [ProfileController::class, 'avatar']);

    // Token-based auth (mobile/native) — works with Bearer token
    Route::post('/auth/logout', [AuthController::class, 'tokenLogout']);
    Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    // Broadcasting auth endpoint for private/presence channels
    Route::post('/broadcasting/auth', function (\Illuminate\Http\Request $request) {
        return \Illuminate\Support\Facades\Broadcast::auth($request);
    });

    // Dashboard — all roles can view, stats scoped by permission in controller
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view');

    // Reusable master-party lookups expose company names only.
    Route::get('/master-data/party-options', [MasterPartyController::class, 'options']);
    Route::get('/master-data/categories', [PartyCategoryController::class, 'index']);

    Route::middleware('permission:master-data.manage')->prefix('master-data')->group(function () {
        Route::get('/parties', [MasterPartyController::class, 'index']);
        Route::post('/parties', [MasterPartyController::class, 'store']);
        Route::get('/parties/{party}', [MasterPartyController::class, 'show']);
        Route::put('/parties/{party}', [MasterPartyController::class, 'update']);
        Route::delete('/parties/{party}', [MasterPartyController::class, 'destroy']);
        Route::post('/categories', [PartyCategoryController::class, 'store']);
        Route::put('/categories/{category}', [PartyCategoryController::class, 'update']);
        Route::delete('/categories/{category}', [PartyCategoryController::class, 'destroy']);
    });

    Route::get('/projects/{project}/reference-settings', [ProjectReferenceController::class, 'show'])
        ->middleware('permission:projects.view');
    Route::put('/projects/{project}/reference-settings', [ProjectReferenceController::class, 'update'])
        ->middleware('permission:master-data.manage');
    Route::get('/projects/{project}/document-references/preview', [ProjectReferenceController::class, 'preview'])
        ->middleware('permission:projects.view');
    Route::post('/projects/{project}/document-references/next', [ProjectReferenceController::class, 'generate'])
        ->middleware('permission:projects.edit');

    /*
    |----------------------------------------------------------------------
    | Projects — full CRUD for "Projects" and "Admin & HR" roles
    |            read-only for "Finances & HR"
    |----------------------------------------------------------------------
    */
    Route::prefix('projects')->group(function () {
        Route::get('/', [ProjectController::class, 'index'])
            ->middleware('permission:projects.view');
        Route::post('/', [ProjectController::class, 'store'])
            ->middleware('permission:projects.create');
        Route::get('/{project}', [ProjectController::class, 'show'])
            ->middleware('permission:projects.view');
        Route::put('/{project}', [ProjectController::class, 'update'])
            ->middleware('permission:projects.edit');
        Route::delete('/{project}', [ProjectController::class, 'destroy'])
            ->middleware('permission:projects.delete');
        Route::post('/{id}/archive', [ProjectController::class, 'archive'])
            ->middleware('permission:projects.edit');
        Route::post('/{id}/unarchive', [ProjectController::class, 'unarchive'])
            ->middleware('permission:projects.edit');

        // Milestones — nested under projects
        Route::prefix('{project}/milestones')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [MilestoneController::class, 'index']);
            Route::post('/', [MilestoneController::class, 'store'])
                ->middleware('permission:projects.edit');
            Route::get('/{milestone}', [MilestoneController::class, 'show']);
            Route::put('/{milestone}', [MilestoneController::class, 'update'])
                ->middleware('permission:projects.edit');
            Route::delete('/{milestone}', [MilestoneController::class, 'destroy'])
                ->middleware('permission:projects.edit');
        });

        // Contract particulars — nested under projects, operates on the project's main contract
        Route::prefix('{project}/contract-particulars')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [ContractParticularsController::class, 'show']);
            Route::put('/', [ContractParticularsController::class, 'update'])->middleware('permission:projects.edit');
        });

        // Org chart — nested under projects; designation/reporting-line fields on project_members
        Route::prefix('{project}/org-chart')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [OrgChartController::class, 'show']);
            Route::put('/', [OrgChartController::class, 'update'])->middleware('permission:projects.edit');
        });

        // Schedule baseline — nested under projects; monthly scheduled physical/financial %
        Route::prefix('{project}/schedule-baseline')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [ScheduleBaselineController::class, 'index']);
            Route::put('/', [ScheduleBaselineController::class, 'replace'])->middleware('permission:projects.edit');
        });

        // Work programme versions — nested under projects; XLSX/MSPDI import with preview + mapping
        Route::prefix('{project}/programme-versions')->group(function () {
            Route::get('/', [ProgrammeVersionController::class, 'index'])->middleware('permission:projects.view');
            Route::post('/preview', [ProgrammeVersionController::class, 'preview'])->middleware('permission:projects.edit');
            Route::post('/import', [ProgrammeVersionController::class, 'import'])->middleware('permission:projects.edit');
            Route::post('/import-mspdi', [ProgrammeVersionController::class, 'importMspdi'])->middleware('permission:projects.edit');
            Route::put('/{version}', [ProgrammeVersionController::class, 'update'])->middleware('permission:projects.edit');
            Route::delete('/{version}', [ProgrammeVersionController::class, 'destroy'])->middleware('permission:projects.edit');
            Route::get('/{version}/activities', [ProgrammeVersionController::class, 'activities'])->middleware('permission:projects.view');
        });

        // Progress periods — nested under projects; monthly physical/financial actuals with computed variance
        Route::prefix('{project}/progress-periods')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [ProgressPeriodController::class, 'index']);
            Route::get('/suggest', [ProgressPeriodController::class, 'suggest']);
            Route::post('/', [ProgressPeriodController::class, 'store'])->middleware('permission:projects.edit');
            Route::put('/{period}', [ProgressPeriodController::class, 'update'])->middleware('permission:projects.edit');
            Route::delete('/{period}', [ProgressPeriodController::class, 'destroy'])->middleware('permission:projects.edit');
        });

        // Monthly reports — nested under projects for listing/creating within a project
        Route::prefix('{project}/monthly-reports')->group(function () {
            Route::get('/', [MonthlyReportController::class, 'indexForProject'])->middleware('permission:reports.view');
            Route::post('/', [MonthlyReportController::class, 'store'])->middleware('permission:reports.manage');
        });

        // Delay notices — nested under projects
        Route::prefix('{project}/delay-notices')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [DelayNoticeController::class, 'index']);
            Route::post('/', [DelayNoticeController::class, 'store'])->middleware('permission:projects.edit');
            Route::put('/{notice}', [DelayNoticeController::class, 'update'])->middleware('permission:projects.edit');
            Route::delete('/{notice}', [DelayNoticeController::class, 'destroy'])->middleware('permission:projects.edit');
        });

        // Tests & commissioning — nested under projects
        Route::prefix('{project}/tests')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [ProjectTestController::class, 'index']);
            Route::post('/', [ProjectTestController::class, 'store'])->middleware('permission:projects.edit');
            Route::put('/{test}', [ProjectTestController::class, 'update'])->middleware('permission:projects.edit');
            Route::delete('/{test}', [ProjectTestController::class, 'destroy'])->middleware('permission:projects.edit');
        });

        // Resource categories — per-project overrides of site-log worker/machinery lists
        Route::prefix('{project}/resource-categories')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [ResourceCategoryController::class, 'index']);
            Route::put('/', [ResourceCategoryController::class, 'replace'])->middleware('permission:projects.edit');
            Route::post('/add', [ResourceCategoryController::class, 'add'])->middleware('permission:projects.edit');
            Route::post('/seed-defaults', [ResourceCategoryController::class, 'seedDefaults'])->middleware('permission:projects.edit');
        });

        // Report images — location, site access and progress photos for the monthly report
        Route::prefix('{project}/report-images')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [ReportImageController::class, 'index']);
            Route::post('/', [ReportImageController::class, 'store'])->middleware('permission:projects.edit');
            Route::put('/{image}', [ReportImageController::class, 'update'])->middleware('permission:projects.edit');
            Route::delete('/{image}', [ReportImageController::class, 'destroy'])->middleware('permission:projects.edit');
            Route::get('/{image}/view', [ReportImageController::class, 'view']);
        });

        // Report parties — nested under projects; extends the existing project_parties table
        // used by Correspondence with report-specific fields, contacts and a logo.
        Route::prefix('{project}/parties')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [ReportPartyController::class, 'index']);
            Route::post('/', [ReportPartyController::class, 'store'])->middleware('permission:projects.edit');
            Route::put('/{party}', [ReportPartyController::class, 'update'])->middleware('permission:projects.edit');
            Route::delete('/{party}', [ReportPartyController::class, 'destroy'])->middleware('permission:projects.edit');
            Route::post('/{party}/logo', [ReportPartyController::class, 'storeLogo'])->middleware('permission:projects.edit');
            Route::get('/{party}/logo', [ReportPartyController::class, 'showLogo']);
        });

        // Site Logs — nested under projects
        Route::prefix('{project}/site-logs')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [SiteLogController::class, 'index']);
            Route::get('/engineers', [SiteLogController::class, 'engineers']);
            Route::post('/', [SiteLogController::class, 'store'])
                ->middleware('permission:projects.edit');
            Route::get('/report/pdf', [SiteLogController::class, 'monthlyReportPdf']);
            Route::get('/report/machinery', [SiteLogController::class, 'machineryReport']);
            Route::get('/{siteLog}', [SiteLogController::class, 'show']);
            Route::post('/{siteLog}/approve', [SiteLogController::class, 'approve']);
            Route::put('/{siteLog}', [SiteLogController::class, 'update'])
                ->middleware('permission:projects.edit');
            Route::delete('/{siteLog}', [SiteLogController::class, 'destroy'])
                ->middleware('permission:projects.edit');
            Route::post('/{siteLog}/files', [SiteLogController::class, 'upload'])
                ->middleware('permission:projects.edit');
            Route::get('/{siteLog}/attachments/{attachment}/download', [SiteLogController::class, 'downloadAttachment']);
        });

        // Documents — nested under projects
        Route::prefix('{project}/documents')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [ProjectDocumentController::class, 'index']);
            Route::post('/', [ProjectDocumentController::class, 'store'])
                ->middleware('permission:projects.edit');
            Route::post('/bulk', [ProjectDocumentController::class, 'storeBulk'])
                ->middleware('permission:projects.edit');
            Route::get('/{document}', [ProjectDocumentController::class, 'show']);
            Route::get('/{document}/download', [ProjectDocumentController::class, 'download']);
            Route::delete('/{document}', [ProjectDocumentController::class, 'destroy'])
                ->middleware('permission:projects.edit');
        });

        // Calendar Events — nested under projects
        Route::prefix('{project}/events')->middleware('permission:projects.view')->group(function () {
            Route::get('/', [CalendarEventController::class, 'index']);
            Route::post('/', [CalendarEventController::class, 'store'])
                ->middleware('permission:projects.edit');
            Route::get('/{event}', [CalendarEventController::class, 'show']);
            Route::put('/{event}', [CalendarEventController::class, 'update'])
                ->middleware('permission:projects.edit');
            Route::delete('/{event}', [CalendarEventController::class, 'destroy'])
                ->middleware('permission:projects.edit');
        });
    });

    /*
    |----------------------------------------------------------------------
    | Project sub-features (global lists) — Milestones, Invoices,
    | Correspondence (NCR/RFA/RFI/RFWI), Discussions, Contracts
    | All gated by projects.view (read) / projects.edit (write)
    |----------------------------------------------------------------------
    */
    Route::prefix('milestones')->group(function () {
        Route::get('/', [MilestoneController::class, 'globalIndex'])->middleware('permission:projects.view');
        Route::post('/', [MilestoneController::class, 'globalStore'])->middleware('permission:projects.edit');
        Route::put('/{id}', [MilestoneController::class, 'globalUpdate'])->middleware('permission:projects.edit');
        Route::delete('/{id}', [MilestoneController::class, 'globalDestroy'])->middleware('permission:projects.edit');
    });

    Route::prefix('monthly-reports')->group(function () {
        Route::get('/', [MonthlyReportController::class, 'index'])->middleware('permission:reports.view');
        Route::prefix('{report}/assets')->group(function () {
            Route::get('/', [MonthlyReportAssetController::class, 'index'])->middleware('permission:reports.view');
            Route::post('/', [MonthlyReportAssetController::class, 'store'])->middleware('permission:reports.manage');
            Route::put('/{asset}', [MonthlyReportAssetController::class, 'update'])->middleware('permission:reports.manage');
            Route::delete('/{asset}', [MonthlyReportAssetController::class, 'destroy'])->middleware('permission:reports.manage');
        });
        Route::get('/{report}/export/pdf', [MonthlyReportController::class, 'exportPdf'])->middleware('permission:reports.view');
        Route::get('/{report}/export/docx', [MonthlyReportController::class, 'exportDocx'])->middleware('permission:reports.view');
        Route::get('/{report}/charts/{key}', [MonthlyReportController::class, 'chart'])->middleware('permission:reports.view');
        Route::get('/{report}', [MonthlyReportController::class, 'show'])->middleware('permission:reports.view');
        Route::put('/{report}', [MonthlyReportController::class, 'update'])->middleware('permission:reports.manage');
        Route::put('/{report}/sections/{key}', [MonthlyReportController::class, 'saveSection'])->middleware('permission:reports.manage');
        Route::post('/{report}/regenerate', [MonthlyReportController::class, 'regenerate'])->middleware('permission:reports.manage');
        Route::post('/{report}/finalise', [MonthlyReportController::class, 'finalise'])->middleware('permission:reports.manage');
        Route::post('/{report}/reopen', [MonthlyReportController::class, 'reopen'])->middleware('permission:reports.manage');
        Route::delete('/{report}', [MonthlyReportController::class, 'destroy'])->middleware('permission:reports.manage');
    });

    Route::prefix('site-forms')->group(function () {
        Route::get('/', [SiteFormController::class, 'index'])->middleware('permission:projects.view');
        Route::get('/next-ref', [SiteFormController::class, 'nextRef'])->middleware('permission:projects.view');
        Route::get('/attachments/{attachment}/download', [SiteFormController::class, 'downloadAttachment'])->middleware('permission:projects.view');
        Route::post('/{id}/export-docx', [SiteFormController::class, 'exportDocx'])->middleware('permission:projects.view');
        Route::get('/{id}', [SiteFormController::class, 'show'])->middleware('permission:projects.view');
        Route::post('/', [SiteFormController::class, 'store'])->middleware('permission:projects.edit');
        Route::put('/{id}', [SiteFormController::class, 'update'])->middleware('permission:projects.edit');
        Route::delete('/{id}', [SiteFormController::class, 'destroy'])->middleware('permission:projects.edit');
        Route::post('/{id}/attachments', [SiteFormController::class, 'uploadAttachment'])->middleware('permission:projects.edit');
        Route::delete('/attachments/{attachment}', [SiteFormController::class, 'deleteAttachment'])->middleware('permission:projects.edit');
    });

    Route::prefix('project-invoices')->group(function () {
        Route::get('/files/{fileId}/download', [ProjectInvoiceController::class, 'downloadFile'])->middleware('permission:projects.view');
        Route::delete('/files/{fileId}', [ProjectInvoiceController::class, 'destroyFile'])->middleware('permission:projects.edit');
        Route::get('/summary', [ProjectInvoiceController::class, 'summary'])->middleware('permission:projects.view');
        Route::get('/by-project', [ProjectInvoiceController::class, 'summaryByProject'])->middleware('permission:projects.view');
        Route::get('/', [ProjectInvoiceController::class, 'index'])->middleware('permission:projects.view');
        Route::post('/', [ProjectInvoiceController::class, 'store'])->middleware('permission:projects.edit');
        Route::get('/{id}', [ProjectInvoiceController::class, 'show'])->middleware('permission:projects.view');
        Route::put('/{id}', [ProjectInvoiceController::class, 'update'])->middleware('permission:projects.edit');
        Route::delete('/{id}', [ProjectInvoiceController::class, 'destroy'])->middleware('permission:projects.edit');
        Route::post('/{id}/files', [ProjectInvoiceController::class, 'storeFiles'])->middleware('permission:projects.edit');
        Route::post('/{id}/payments', [ProjectInvoiceController::class, 'storePayment'])->middleware('permission:projects.edit');
        Route::delete('/payments/{paymentId}', [ProjectInvoiceController::class, 'destroyPayment'])->middleware('permission:projects.edit');
    });

    // Project Finance redesign — separate CRUD resources and filtered reporting.
    Route::get('materials', [\App\Http\Controllers\Api\MaterialController::class, 'index'])->middleware('permission:projects.view');
    Route::post('materials', [\App\Http\Controllers\Api\MaterialController::class, 'store'])->middleware('permission:projects.edit');
    Route::put('materials/{id}', [\App\Http\Controllers\Api\MaterialController::class, 'update'])->middleware('permission:projects.edit');
    Route::prefix('project-finance')->group(function () {
        Route::get('/reports/chart', [ProjectFinanceController::class, 'chart'])->middleware('permission:projects.view');
        Route::post('/import', [ProjectFinanceController::class, 'import'])->middleware('permission:projects.edit');
        Route::get('/{resource}/export', [ProjectFinanceController::class, 'export'])->middleware('permission:projects.view');
        Route::get('/{resource}', [ProjectFinanceController::class, 'index'])->middleware('permission:projects.view');
        Route::post('/{resource}', [ProjectFinanceController::class, 'store'])->middleware('permission:projects.edit');
        Route::put('/{resource}/{id}', [ProjectFinanceController::class, 'update'])->middleware('permission:projects.edit');
        Route::delete('/{resource}/{id}', [ProjectFinanceController::class, 'destroy'])->middleware('permission:projects.edit');
    });

    // Admin-managed correspondence types (drives the dynamic tabs)
    Route::prefix('correspondence-types')->group(function () {
        Route::get('/', [CorrespondenceTypeController::class, 'index'])->middleware('permission:projects.view');
        Route::post('/', [CorrespondenceTypeController::class, 'store'])->middleware('permission:projects.edit');
        Route::put('/{id}', [CorrespondenceTypeController::class, 'update'])->middleware('permission:projects.edit');
        Route::delete('/{id}', [CorrespondenceTypeController::class, 'destroy'])->middleware('permission:projects.edit');
    });

    Route::prefix('correspondence-rfa-subtypes')->group(function () {
        Route::get('/', [CorrespondenceRfaSubtypeController::class, 'index'])->middleware('permission:projects.view');
        Route::post('/', [CorrespondenceRfaSubtypeController::class, 'store'])->middleware('permission:projects.edit');
        Route::delete('/{id}', [CorrespondenceRfaSubtypeController::class, 'destroy'])->middleware('permission:projects.edit');
    });

    Route::prefix('correspondence')->group(function () {
        Route::post('/import/preview', [CorrespondenceImportController::class, 'preview'])->middleware('permission:projects.edit');
        Route::post('/import', [CorrespondenceImportController::class, 'import'])->middleware('permission:projects.edit');
        Route::get('/register', [CorrespondenceRegisterController::class, 'index'])->middleware('permission:projects.view');
        Route::get('/register/export', [CorrespondenceRegisterController::class, 'export'])->middleware('permission:projects.view');
        Route::get('/files/{fileId}/download', [CorrespondenceController::class, 'downloadFile'])->middleware('permission:projects.view');
        Route::delete('/files/{fileId}', [CorrespondenceController::class, 'destroyFile'])->middleware('permission:projects.edit');
        Route::get('/', [CorrespondenceController::class, 'index'])->middleware('permission:projects.view');
        Route::post('/', [CorrespondenceController::class, 'store'])->middleware('permission:projects.edit');
        Route::get('/{id}', [CorrespondenceController::class, 'show'])->middleware('permission:projects.view');
        Route::put('/{id}', [CorrespondenceController::class, 'update'])->middleware('permission:projects.edit');
        Route::delete('/{id}', [CorrespondenceController::class, 'destroy'])->middleware('permission:projects.edit');
        Route::post('/{id}/files', [CorrespondenceController::class, 'storeFiles'])->middleware('permission:projects.edit');
        Route::get('/{id}/events', [CorrespondenceController::class, 'events'])->middleware('permission:projects.view');
        Route::get('/{id}/pdf', [CorrespondenceController::class, 'pdf'])->middleware('permission:projects.view');
        Route::post('/{id}/handover', [CorrespondenceController::class, 'handOver'])->middleware('permission:projects.edit');
        Route::post('/{id}/note', [CorrespondenceController::class, 'note'])->middleware('permission:projects.edit');
        Route::post('/{id}/status', [CorrespondenceController::class, 'changeStatus'])->middleware('permission:projects.edit');
        Route::patch('/{id}/close-dates', [CorrespondenceController::class, 'updateCloseDates'])->middleware('permission:projects.edit');
        Route::post('/{id}/close', [CorrespondenceController::class, 'close'])->middleware('permission:projects.edit');
        Route::post('/{id}/reopen', [CorrespondenceController::class, 'reopen'])->middleware('permission:projects.edit');
    });

    // Project sites (Ciri 25) — multiple sites/zones per project
    Route::prefix('project-sites')->group(function () {
        Route::get('/', [ProjectSiteController::class, 'index'])->middleware('permission:projects.view');
        Route::post('/', [ProjectSiteController::class, 'store'])->middleware('permission:projects.edit');
        Route::put('/{id}', [ProjectSiteController::class, 'update'])->middleware('permission:projects.edit');
        Route::delete('/{id}', [ProjectSiteController::class, 'destroy'])->middleware('permission:projects.edit');
    });

    // Project parties (Batch 7) — flexible set of parties per project
    Route::prefix('project-parties')->group(function () {
        Route::get('/', [ProjectPartyController::class, 'index'])->middleware('permission:projects.view');
        Route::post('/', [ProjectPartyController::class, 'store'])->middleware('permission:projects.edit');
        Route::put('/{id}', [ProjectPartyController::class, 'update'])->middleware('permission:projects.edit');
        Route::delete('/{id}', [ProjectPartyController::class, 'destroy'])->middleware('permission:projects.edit');
    });

    Route::prefix('project-discussions')->group(function () {
        Route::get('/', [DiscussionController::class, 'index'])->middleware('permission:projects.view');
        Route::post('/', [DiscussionController::class, 'store'])->middleware('permission:projects.view');
        Route::delete('/{id}', [DiscussionController::class, 'destroy'])->middleware('permission:projects.view');
    });

    Route::prefix('project-contracts')->group(function () {
        Route::get('/files/{fileId}/download', [ContractController::class, 'downloadFile'])->middleware('permission:projects.view');
        Route::get('/files/{fileId}/view', [ContractController::class, 'viewFile'])->middleware('permission:projects.view');
        Route::delete('/files/{fileId}', [ContractController::class, 'destroyFile'])->middleware('permission:projects.edit');
        Route::delete('/boq-items/{itemId}', [ContractController::class, 'destroyBoqItem'])->middleware('permission:projects.edit');
        Route::get('/', [ContractController::class, 'index'])->middleware('permission:projects.view');
        Route::post('/', [ContractController::class, 'store'])->middleware('permission:projects.edit');
        Route::get('/{id}', [ContractController::class, 'show'])->middleware('permission:projects.view');
        Route::put('/{id}', [ContractController::class, 'update'])->middleware('permission:projects.edit');
        Route::delete('/{id}', [ContractController::class, 'destroy'])->middleware('permission:projects.edit');
        Route::post('/{id}/files', [ContractController::class, 'storeFiles'])->middleware('permission:projects.edit');
        Route::post('/{id}/bq-file', [ContractController::class, 'storeBqFile'])->middleware('permission:projects.edit');
        Route::get('/{id}/bq-file', [ContractController::class, 'viewBqFile'])->middleware('permission:projects.view');
        Route::delete('/{id}/bq-file', [ContractController::class, 'destroyBqFile'])->middleware('permission:projects.edit');
        // Drawings folder store (Ciri 4) — bulk/folder upload
        Route::get('/{id}/drawings', [ContractController::class, 'indexDrawings'])->middleware('permission:projects.view');
        Route::post('/{id}/drawings', [ContractController::class, 'storeDrawings'])->middleware('permission:projects.edit');
        Route::get('/drawings/{attachmentId}/download', [ContractController::class, 'downloadDrawing'])->middleware('permission:projects.view');
        Route::get('/drawings/{attachmentId}/view', [ContractController::class, 'viewDrawing'])->middleware('permission:projects.view');
        Route::delete('/drawings/{attachmentId}', [ContractController::class, 'destroyDrawing'])->middleware('permission:projects.edit');
        Route::get('/boq-template', [ContractController::class, 'downloadBoqTemplate'])->middleware('permission:projects.view');
        Route::get('/{id}/boq-items', [ContractController::class, 'indexBoqItems'])->middleware('permission:projects.view');
        Route::post('/{id}/boq-items/import', [ContractController::class, 'importBoq'])->middleware('permission:projects.edit');
        Route::post('/{id}/boq-items', [ContractController::class, 'storeBoqItem'])->middleware('permission:projects.edit');
    });

    /*
    |----------------------------------------------------------------------
    | Tasks — full CRUD for "Projects" and "Admin & HR"
    |          read-only for "Finances & HR"
    |----------------------------------------------------------------------
    */
    Route::prefix('tasks')->group(function () {
        Route::get('/', [TaskController::class, 'index'])
            ->middleware('permission:tasks.view');
        Route::post('/', [TaskController::class, 'store'])
            ->middleware('permission:tasks.create');
        Route::get('/{task}/attachments/{attachment}/download', [TaskController::class, 'downloadAttachment'])
            ->middleware('permission:tasks.view');
        Route::get('/{task}', [TaskController::class, 'show'])
            ->middleware('permission:tasks.view');
        Route::put('/{task}', [TaskController::class, 'update'])
            ->middleware('permission:tasks.edit');
        Route::delete('/{task}', [TaskController::class, 'destroy'])
            ->middleware('permission:tasks.delete');
    });

    /*
    |----------------------------------------------------------------------
    | Clients — full CRUD for "Projects" and "Admin & HR"
    |            read-only for "Finances & HR"
    |----------------------------------------------------------------------
    */
    Route::prefix('clients')->group(function () {
        Route::get('/', [ClientController::class, 'index'])
            ->middleware('permission:clients.view');
        Route::post('/', [ClientController::class, 'store'])
            ->middleware('permission:clients.create');
        Route::get('/{client}', [ClientController::class, 'show'])
            ->middleware('permission:clients.view');
        Route::put('/{client}', [ClientController::class, 'update'])
            ->middleware('permission:clients.edit');
        Route::delete('/{client}', [ClientController::class, 'destroy'])
            ->middleware('permission:clients.delete');
    });

    /*
    |----------------------------------------------------------------------
    | Users — full CRUD for "Admin & HR" and "Finances & HR"
    |          read-only for "Projects"
    |----------------------------------------------------------------------
    */
    Route::prefix('users')->group(function () {
        Route::get('/', [UserController::class, 'index'])
            ->middleware('permission:users.view');
        Route::post('/', [UserController::class, 'store'])
            ->middleware('permission:users.create');
        Route::get('/{user}', [UserController::class, 'show'])
            ->middleware('permission:users.view');
        Route::put('/{user}', [UserController::class, 'update'])
            ->middleware('permission:users.edit');
        Route::patch('/{user}/direct-reporting', [UserController::class, 'updateDirectReporting'])
            ->middleware('permission:staff.edit');
        Route::delete('/{user}', [UserController::class, 'destroy'])
            ->middleware('permission:users.delete');
        Route::patch('/{user}/approve', [UserController::class, 'approve'])
            ->middleware('permission:users.approve');
        Route::patch('/{user}/reject', [UserController::class, 'reject'])
            ->middleware('permission:users.approve');
    });

    /*
    |----------------------------------------------------------------------
    | Departments — full CRUD for "Admin & HR" and "Finances & HR"
    |                read-only for "Projects"
    |----------------------------------------------------------------------
    */
    Route::prefix('departments')->group(function () {
        Route::get('/', [DepartmentController::class, 'index'])
            ->middleware('permission:departments.view');
        Route::post('/', [DepartmentController::class, 'store'])
            ->middleware('permission:departments.create');
        Route::get('/{department}', [DepartmentController::class, 'show'])
            ->middleware('permission:departments.view');
        Route::put('/{department}', [DepartmentController::class, 'update'])
            ->middleware('permission:departments.edit');
        Route::delete('/{department}', [DepartmentController::class, 'destroy'])
            ->middleware('permission:departments.delete');
    });

    /*
    |----------------------------------------------------------------------
    | Designations — full CRUD for "Admin & HR" and "Finances & HR"
    |                  read-only for "Projects"
    |----------------------------------------------------------------------
    */
    Route::prefix('designations')->group(function () {
        Route::get('/', [DesignationController::class, 'index'])
            ->middleware('permission:designations.view');
        Route::post('/', [DesignationController::class, 'store'])
            ->middleware('permission:designations.create');
        Route::get('/{designation}', [DesignationController::class, 'show'])
            ->middleware('permission:designations.view');
        Route::put('/{designation}', [DesignationController::class, 'update'])
            ->middleware('permission:designations.edit');
        Route::delete('/{designation}', [DesignationController::class, 'destroy'])
            ->middleware('permission:designations.delete');
    });

    /*
    |----------------------------------------------------------------------
    | Mail Settings — SMTP configuration, admin-only
    |----------------------------------------------------------------------
    */
    Route::prefix('settings/mail')->group(function () {
        Route::get('/', [MailSettingController::class, 'show'])
            ->middleware('permission:settings.view');
        Route::get('/status', [MailSettingController::class, 'status'])
            ->middleware('permission:settings.view');
        Route::put('/', [MailSettingController::class, 'update'])
            ->middleware('permission:settings.manage');
        Route::post('/test', [MailSettingController::class, 'test'])
            ->middleware('permission:settings.manage');
    });

    /*
    |----------------------------------------------------------------------
    | Roles & Permissions — "Admin & HR" only
    |----------------------------------------------------------------------
    */
    Route::prefix('roles')->middleware('permission:roles.view')->group(function () {
        Route::get('/', [RoleController::class, 'index']);
        Route::post('/', [RoleController::class, 'store'])
            ->middleware('permission:roles.create');
        Route::get('/{role}', [RoleController::class, 'show']);
        Route::put('/{role}', [RoleController::class, 'update'])
            ->middleware('permission:roles.edit');
        Route::delete('/{role}', [RoleController::class, 'destroy'])
            ->middleware('permission:roles.delete');
    });

    Route::get('/permissions', [RoleController::class, 'permissions'])
        ->middleware('permission:roles.view');

    // Per-user access (direct module grants + manager/director flags)
    Route::get('/users/{user}/access', [UserAccessController::class, 'show'])
        ->middleware('permission:roles.view');
    Route::put('/users/{user}/access', [UserAccessController::class, 'update'])
        ->middleware('permission:roles.edit');

    /*
    |----------------------------------------------------------------------
    | Attendance — upload, view, manage attendance records
    |              "Admin & HR" and "Finances & HR" can upload/manage
    |----------------------------------------------------------------------
    */
    Route::prefix('attendance')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])
            ->middleware('permission:attendance.view');
        Route::post('/upload', [AttendanceController::class, 'upload'])
            ->middleware('permission:attendance.upload');
        Route::get('/summary', [AttendanceController::class, 'summary'])
            ->middleware('permission:attendance.view');
        Route::get('/uploads', [AttendanceController::class, 'uploadHistory'])
            ->middleware('permission:attendance.view');
        Route::get('/{attendance}', [AttendanceController::class, 'show'])
            ->middleware('permission:attendance.view');
        Route::delete('/batch/{batch}', [AttendanceController::class, 'deleteBatch'])
            ->middleware('permission:attendance.delete');
    });

    /*
    |----------------------------------------------------------------------
    | Payroll — generate, approve, manage payroll records
    |            "Admin & HR" and "Finances & HR" can manage
    |----------------------------------------------------------------------
    */
    Route::prefix('payroll')->group(function () {
        Route::get('/', [AttendanceController::class, 'payrollIndex'])
            ->middleware('permission:payroll.view');
        Route::post('/generate', [AttendanceController::class, 'generatePayroll'])
            ->middleware('permission:payroll.generate');
        Route::get('/summary', [AttendanceController::class, 'payrollSummary'])
            ->middleware('permission:payroll.view');
        Route::get('/config', [AttendanceController::class, 'payrollConfig'])
            ->middleware('permission:payroll.view');
        // Statutory / payslip / EA form (literal segments before /{payroll})
        Route::post('/batch-email', [PayrollController::class, 'batchEmail'])
            ->middleware('permission:payroll.email');
        Route::get('/ea-form/{employee}/{year}', [PayrollController::class, 'eaForm'])
            ->middleware('permission:payroll.ea-form');
        Route::get('/{payroll}', [AttendanceController::class, 'payrollShow'])
            ->middleware('permission:payroll.view');
        Route::patch('/{payroll}/approve', [AttendanceController::class, 'payrollApprove'])
            ->middleware('permission:payroll.approve');
        Route::patch('/{payroll}/mark-paid', [AttendanceController::class, 'payrollMarkPaid'])
            ->middleware('permission:payroll.approve');
        Route::patch('/{payroll}/recalculate', [PayrollController::class, 'recalculate'])
            ->middleware('permission:payroll.generate');
        Route::get('/{payroll}/payslip', [PayrollController::class, 'payslip'])
            ->middleware('permission:payroll.view');
        Route::post('/{payroll}/email-payslip', [PayrollController::class, 'emailPayslip'])
            ->middleware('permission:payroll.email');
    });

    /*
    |----------------------------------------------------------------------
    | Finance — Invoices, Expenses, Financial Reports
    |            "Admin & HR" and "Finances & HR" have full access
    |            "Projects" has view-only access
    |----------------------------------------------------------------------
    */

    // Finance overview & reports
    Route::prefix('finance')->middleware('permission:finance.view')->group(function () {
        Route::get('/overview', [FinanceController::class, 'overview']);
        Route::get('/monthly-summary', [FinanceController::class, 'monthlySummary']);
        Route::get('/budget-vs-actual', [FinanceController::class, 'budgetVsActual']);
    });

    // Invoices
    Route::prefix('invoices')->group(function () {
        Route::get('/', [InvoiceController::class, 'index'])
            ->middleware('permission:finance.view');
        Route::post('/', [InvoiceController::class, 'store'])
            ->middleware('permission:finance.manage-budgets');
        Route::get('/{invoice}', [InvoiceController::class, 'show'])
            ->middleware('permission:finance.view');
        Route::put('/{invoice}', [InvoiceController::class, 'update'])
            ->middleware('permission:finance.manage-budgets');
        Route::delete('/{invoice}', [InvoiceController::class, 'destroy'])
            ->middleware('permission:finance.manage-budgets');
        Route::post('/{invoice}/payments', [InvoiceController::class, 'recordPayment'])
            ->middleware('permission:finance.manage-budgets');
        Route::patch('/{invoice}/mark-sent', [InvoiceController::class, 'markAsSent'])
            ->middleware('permission:finance.manage-budgets');
        Route::get('/{invoice}/pdf', [InvoiceController::class, 'downloadPdf'])
            ->middleware('permission:finance.view');
        Route::get('/{invoice}/pdf/preview', [InvoiceController::class, 'previewPdf'])
            ->middleware('permission:finance.view');
    });

    // Expenses
    Route::prefix('expenses')->group(function () {
        Route::get('/', [ExpenseController::class, 'index'])
            ->middleware('permission:finance.view');
        Route::post('/', [ExpenseController::class, 'store'])
            ->middleware('permission:finance.manage-budgets');
        Route::delete('/{expense}', [ExpenseController::class, 'destroy'])
            ->middleware('permission:finance.manage-budgets');
        Route::patch('/{expense}/approve', [ExpenseController::class, 'approve'])
            ->middleware('permission:finance.approve-expenses');
        Route::patch('/{expense}/reject', [ExpenseController::class, 'reject'])
            ->middleware('permission:finance.approve-expenses');
    });

    /*
    |----------------------------------------------------------------------
    | Safety (OSHA) — Incidents, Hazards, Meetings, Checklists
    |                 "Admin & HR" and "Projects" have full access
    |                 "Finances & HR" has view-only access
    |----------------------------------------------------------------------
    */

    // Safety overview
    Route::get('/safety/overview', [SafetyController::class, 'overview'])
        ->middleware('permission:safety.view');

    // Incidents
    Route::prefix('safety/hirarc')->group(function () {
        Route::get('/', [HirarcController::class, 'index'])->middleware('permission:safety.view');
        Route::post('/', [HirarcController::class, 'store'])->middleware('permission:safety.create');
        Route::get('/{id}', [HirarcController::class, 'show'])->middleware('permission:safety.view');
        Route::put('/{id}', [HirarcController::class, 'update'])->middleware('permission:safety.manage');
        Route::delete('/{id}', [HirarcController::class, 'destroy'])->middleware('permission:safety.manage');
        Route::post('/{id}/files', [HirarcController::class, 'upload'])->middleware('permission:safety.create');
        Route::get('/{id}/attachments/{attachment}/download', [HirarcController::class, 'downloadAttachment'])->middleware('permission:safety.view');
    });

    // ── Permit To Work (PTW) ──
    Route::prefix('safety/permits')->group(function () {
        Route::get('/', [WorkPermitController::class, 'index'])->middleware('permission:safety.view');
        Route::post('/', [WorkPermitController::class, 'store'])->middleware('permission:safety.create');
        Route::get('/{id}', [WorkPermitController::class, 'show'])->middleware('permission:safety.view');
        Route::put('/{id}', [WorkPermitController::class, 'update'])->middleware('permission:safety.create');
        Route::post('/{id}/submit', [WorkPermitController::class, 'submit'])->middleware('permission:safety.create');
        Route::post('/{id}/approve', [WorkPermitController::class, 'approve'])->middleware('permission:safety.manage');
        Route::post('/{id}/reject', [WorkPermitController::class, 'reject'])->middleware('permission:safety.manage');
        Route::post('/{id}/close', [WorkPermitController::class, 'close'])->middleware('permission:safety.manage');
        Route::post('/{id}/files', [WorkPermitController::class, 'upload'])->middleware('permission:safety.create');
        Route::get('/{id}/attachments/{attachment}/download', [WorkPermitController::class, 'downloadAttachment'])->middleware('permission:safety.view');
    });

    Route::prefix('safety/incidents')->group(function () {
        Route::get('/', [SafetyController::class, 'incidents'])
            ->middleware('permission:safety.view');
        Route::post('/', [SafetyController::class, 'storeIncident'])
            ->middleware('permission:safety.create');
        Route::get('/{id}', [SafetyController::class, 'showIncident'])
            ->middleware('permission:safety.view');
        Route::put('/{id}', [SafetyController::class, 'updateIncident'])
            ->middleware('permission:safety.manage');
        Route::get('/{id}/pdf', [SafetyController::class, 'incidentPdf'])
            ->middleware('permission:safety.view');
    });

    // Hazards
    Route::prefix('safety/hazards')->group(function () {
        Route::get('/', [SafetyController::class, 'hazards'])
            ->middleware('permission:safety.view');
        Route::post('/', [SafetyController::class, 'storeHazard'])
            ->middleware('permission:safety.create');
        Route::put('/{id}', [SafetyController::class, 'updateHazard'])
            ->middleware('permission:safety.manage');
        Route::get('/{id}/pdf', [SafetyController::class, 'hazardPdf'])
            ->middleware('permission:safety.view');
    });

    // Toolbox Meetings
    Route::prefix('safety/meetings')->group(function () {
        Route::get('/', [SafetyController::class, 'meetings'])
            ->middleware('permission:safety.view');
        Route::post('/', [SafetyController::class, 'storeMeeting'])
            ->middleware('permission:safety.create');
        Route::get('/{id}', [SafetyController::class, 'showMeeting'])
            ->middleware('permission:safety.view');
        Route::get('/{id}/pdf', [SafetyController::class, 'meetingPdf'])
            ->middleware('permission:safety.view');
    });

    // Compliance Checklists
    Route::prefix('safety/checklists')->group(function () {
        Route::get('/', [SafetyController::class, 'checklists'])
            ->middleware('permission:safety.view');
        Route::post('/', [SafetyController::class, 'storeChecklist'])
            ->middleware('permission:safety.create');
        Route::get('/{id}', [SafetyController::class, 'showChecklist'])
            ->middleware('permission:safety.view');
        Route::get('/{id}/pdf', [SafetyController::class, 'checklistPdf'])
            ->middleware('permission:safety.view');
    });

    // Safety photo uploads
    // ── Safety Statistics + man-hours ──
    Route::get('/safety/statistics', [SafetyStatisticsController::class, 'index'])->middleware('permission:safety.view');
    Route::prefix('safety/man-hours')->group(function () {
        Route::get('/', [SafetyStatisticsController::class, 'manHoursIndex'])->middleware('permission:safety.view');
        Route::post('/', [SafetyStatisticsController::class, 'manHoursStore'])->middleware('permission:safety.manage');
        Route::delete('/{id}', [SafetyStatisticsController::class, 'manHoursDestroy'])->middleware('permission:safety.manage');
    });

    Route::post('/safety/{type}/{id}/photos', [SafetyController::class, 'uploadPhotos'])
        ->middleware('permission:safety.create');

    /*
    |----------------------------------------------------------------------
    | Environmental — Waste Tracking, Site Inspections, Audits
    |                 "Admin & HR" and "Projects" have full access
    |                 "Finances & HR" has view-only access
    |----------------------------------------------------------------------
    */

    // Environmental overview
    Route::get('/environmental/overview', [EnvironmentalController::class, 'overview'])
        ->middleware('permission:environmental.view');

    // Waste Records
    Route::prefix('environmental/waste')->group(function () {
        Route::get('/', [EnvironmentalController::class, 'wasteRecords'])
            ->middleware('permission:environmental.view');
        Route::post('/', [EnvironmentalController::class, 'storeWaste'])
            ->middleware('permission:environmental.create');
        Route::put('/{id}', [EnvironmentalController::class, 'updateWaste'])
            ->middleware('permission:environmental.manage');
    });

    // Site Inspections
    Route::prefix('environmental/inspections')->group(function () {
        Route::get('/', [EnvironmentalController::class, 'inspections'])
            ->middleware('permission:environmental.view');
        Route::post('/', [EnvironmentalController::class, 'storeInspection'])
            ->middleware('permission:environmental.create');
        Route::get('/{id}', [EnvironmentalController::class, 'showInspection'])
            ->middleware('permission:environmental.view');
        Route::put('/{id}', [EnvironmentalController::class, 'updateInspection'])
            ->middleware('permission:environmental.manage');
        Route::get('/{id}/pdf', [EnvironmentalController::class, 'inspectionPdf'])
            ->middleware('permission:environmental.view');
    });

    // Environmental Audits
    Route::prefix('environmental/audits')->group(function () {
        Route::get('/', [EnvironmentalController::class, 'audits'])
            ->middleware('permission:environmental.view');
        Route::post('/', [EnvironmentalController::class, 'storeAudit'])
            ->middleware('permission:environmental.create');
        Route::get('/{id}', [EnvironmentalController::class, 'showAudit'])
            ->middleware('permission:environmental.view');
        Route::put('/{id}', [EnvironmentalController::class, 'updateAudit'])
            ->middleware('permission:environmental.manage');
        Route::get('/{id}/pdf', [EnvironmentalController::class, 'auditPdf'])
            ->middleware('permission:environmental.view');
    });

    // Environmental photo uploads
    Route::post('/environmental/{type}/{id}/photos', [EnvironmentalController::class, 'uploadPhotos'])
        ->middleware('permission:environmental.create');

    // Water Quality Monitoring + per-project environment settings + monthly environment reports
    Route::prefix('environment')->group(function () {
        Route::prefix('documents')->group(function () {
            Route::get('/', [EnvironmentDocumentController::class, 'index'])->middleware('permission:environmental.view');
            Route::post('/', [EnvironmentDocumentController::class, 'store'])->middleware('permission:environmental.create');
            Route::get('/{document}/download', [EnvironmentDocumentController::class, 'download'])->middleware('permission:environmental.view');
            Route::delete('/{document}', [EnvironmentDocumentController::class, 'destroy'])->middleware('permission:environmental.manage');
        });
        Route::prefix('water-quality')->group(function () {
            Route::get('/', [WaterQualityController::class, 'index'])
                ->middleware('permission:environmental.view');
            Route::get('/{id}/pdf', [WaterQualityController::class, 'pdf'])
                ->middleware('permission:environmental.view');
            Route::get('/{id}', [WaterQualityController::class, 'show'])
                ->middleware('permission:environmental.view');
            Route::post('/', [WaterQualityController::class, 'store'])
                ->middleware('permission:environmental.create');
            Route::put('/{id}', [WaterQualityController::class, 'update'])
                ->middleware('permission:environmental.manage');
            Route::delete('/{id}', [WaterQualityController::class, 'destroy'])
                ->middleware('permission:environmental.manage');
        });

        Route::prefix('settings')->group(function () {
            Route::get('/{project}', [EnvironmentProjectSettingController::class, 'show'])
                ->middleware('permission:environmental.view');
            Route::get('/{project}/image/{kind}', [EnvironmentProjectSettingController::class, 'image'])
                ->middleware('permission:environmental.view');
            Route::put('/{project}', [EnvironmentProjectSettingController::class, 'update'])
                ->middleware('permission:environmental.manage');
            Route::post('/{project}/image', [EnvironmentProjectSettingController::class, 'uploadImage'])
                ->middleware('permission:environmental.manage');
            Route::delete('/{project}/image/{kind}', [EnvironmentProjectSettingController::class, 'deleteImage'])
                ->middleware('permission:environmental.manage');
        });

        // export routes added by the exporter work order
        Route::prefix('reports')->group(function () {
            Route::get('/assets/{asset}/download', [EnvironmentReportController::class, 'downloadAsset'])
                ->middleware('permission:environmental.view');
            Route::put('/assets/{asset}', [EnvironmentReportController::class, 'updateAsset'])
                ->middleware('permission:environmental.manage');
            Route::delete('/assets/{asset}', [EnvironmentReportController::class, 'destroyAsset'])
                ->middleware('permission:environmental.manage');

            Route::get('/', [EnvironmentReportController::class, 'index'])
                ->middleware('permission:environmental.view');
            Route::post('/', [EnvironmentReportController::class, 'store'])
                ->middleware('permission:environmental.create');
            Route::get('/{id}/export/pdf', [EnvironmentReportController::class, 'exportPdf'])
                ->middleware('permission:environmental.view');
            Route::get('/{id}/export/docx', [EnvironmentReportController::class, 'exportDocx'])
                ->middleware('permission:environmental.view');
            Route::get('/{id}', [EnvironmentReportController::class, 'show'])
                ->middleware('permission:environmental.view');
            Route::put('/{id}', [EnvironmentReportController::class, 'update'])
                ->middleware('permission:environmental.manage');
            Route::delete('/{id}', [EnvironmentReportController::class, 'destroy'])
                ->middleware('permission:environmental.manage');
            Route::post('/{id}/regenerate/{section}', [EnvironmentReportController::class, 'regenerate'])
                ->middleware('permission:environmental.manage');
            Route::post('/{id}/finalise', [EnvironmentReportController::class, 'finalise'])
                ->middleware('permission:environmental.manage');
            Route::post('/{id}/reopen', [EnvironmentReportController::class, 'reopen'])
                ->middleware('permission:environmental.manage');
            Route::get('/{id}/assets', [EnvironmentReportController::class, 'assets'])
                ->middleware('permission:environmental.view');
            Route::post('/{id}/assets', [EnvironmentReportController::class, 'storeAsset'])
                ->middleware('permission:environmental.manage');
        });
    });

    /*
    |----------------------------------------------------------------------
    | Chat — real-time messaging (all authenticated users)
    |----------------------------------------------------------------------
    */
    Route::prefix('chat')->group(function () {
        Route::get('/rooms', [ChatController::class, 'rooms']);
        Route::post('/rooms/private', [ChatController::class, 'privateRoom']);
        Route::post('/rooms/group', [ChatController::class, 'createGroup']);
        Route::get('/rooms/{roomId}/messages', [ChatController::class, 'messages']);
        Route::post('/rooms/{roomId}/messages', [ChatController::class, 'sendMessage']);
        Route::post('/rooms/{roomId}/files', [ChatController::class, 'sendFile']);
        Route::post('/rooms/{roomId}/read', [ChatController::class, 'markRead']);
        Route::get('/unread-count', [ChatController::class, 'unreadCount']);
    });

    /*
    |----------------------------------------------------------------------
    | Internal Email — REMOVED 7 Sep 2026 (plan Ciri 10)
    |----------------------------------------------------------------------
    |
    | The module was never used: internal_emails, email_recipients and
    | email_attachments were all empty in production when it was withdrawn.
    |
    | Routes and the UI are gone. The controller, service, models and database
    | tables are deliberately left in place for now — plan 10.3 stages this
    | removal so it stays reversible through an observation period, and 26.3's
    | "use status, never delete" applies to schema too. Dropping the tables is a
    | separate, backed-up step.
    |
    */

    /*
    |----------------------------------------------------------------------
    | Notifications — available to all authenticated users
    |----------------------------------------------------------------------
    */
    /*
    |----------------------------------------------------------------------
    | Memos (internal)
    |----------------------------------------------------------------------
    */
    Route::prefix('memos')->middleware('permission:memos.view')->group(function () {
        Route::get('/', [MemoController::class, 'index']);
        Route::get('/unread-count', [MemoController::class, 'unreadCount']);
        Route::post('/send', [MemoController::class, 'send']);
        Route::get('/{id}/attachments/{attachment}/download', [MemoController::class, 'downloadAttachment']);
        Route::get('/{id}', [MemoController::class, 'show']);
        Route::patch('/{id}/read', [MemoController::class, 'markAsRead']);
    });

    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::patch('/{notification}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead']);
        Route::delete('/delete-all', [NotificationController::class, 'destroyAll']);
        Route::delete('/{notification}', [NotificationController::class, 'destroy']);
    });

    /*
    |----------------------------------------------------------------------
    | Staff — employee registry
    |----------------------------------------------------------------------
    */
    Route::prefix('employees')->group(function () {
        Route::get('/', [EmployeeController::class, 'index'])->middleware('permission:staff.view');
        Route::post('/', [EmployeeController::class, 'store'])->middleware('permission:staff.create');
        Route::get('/{id}', [EmployeeController::class, 'show'])->middleware('permission:staff.view');
        Route::get('/{id}/photo', [EmployeeController::class, 'photo'])->middleware('permission:staff.view');
        Route::get('/{id}/projects', [EmployeeController::class, 'projects'])->middleware('permission:staff.view');
        Route::put('/{id}', [EmployeeController::class, 'update'])->middleware('permission:staff.edit');
        Route::delete('/{id}', [EmployeeController::class, 'destroy'])->middleware('permission:staff.delete');
    });

    /*
    |----------------------------------------------------------------------
    | Leave Management (HR)
    |----------------------------------------------------------------------
    */
    Route::prefix('leaves')->group(function () {
        Route::get('/', [LeaveController::class, 'index'])->middleware('permission:leave.view');
        Route::get('/balance', [LeaveController::class, 'balance'])->middleware('permission:leave.view');
        Route::get('/pending-approvals', [LeaveController::class, 'pendingApprovals'])->middleware('permission:leave.view');
        Route::get('/fileable-employees', [LeaveController::class, 'fileableEmployees'])->middleware('permission:leave.request');
        Route::get('/to-record', [LeaveController::class, 'toRecord'])->middleware('permission:leave.manage');
        Route::get('/my-employee', [LeaveController::class, 'myEmployee'])->middleware('permission:leave.request');
        Route::post('/', [LeaveController::class, 'store'])->middleware('permission:leave.request');
        // Preview the day breakdown before submitting; controller restricts a
        // non-admin to their own employee record.
        Route::post('/preview', [LeaveController::class, 'preview'])->middleware('permission:leave.request,leave.manage');
        Route::get('/{id}', [LeaveController::class, 'show'])->middleware('permission:leave.view');
        Route::get('/{id}/attachment', [LeaveController::class, 'downloadAttachment'])->middleware('permission:leave.view');
        Route::get('/{id}/approval-proof', [LeaveController::class, 'downloadApprovalProof'])->middleware('permission:leave.view');
        // Gate is leave.view so designated per-type approvers (who may only hold the Employee
        // role) can reach the endpoint; LeaveService enforces stage-level authorization.
        Route::post('/{id}/approve', [LeaveController::class, 'approve'])->middleware('permission:leave.view');
        Route::post('/{id}/reject', [LeaveController::class, 'reject'])->middleware('permission:leave.view');
        Route::post('/{id}/record', [LeaveController::class, 'record'])->middleware('permission:leave.manage');
        Route::post('/{id}/cancel', [LeaveController::class, 'cancel'])->middleware('permission:leave.request');
    });
    Route::prefix('leave-types')->group(function () {
        // Anyone who can request leave must be able to read the available types.
        Route::get('/', [LeaveController::class, 'types'])->middleware('permission:leave.view,leave.request');
        Route::post('/', [LeaveController::class, 'storeType'])->middleware('permission:leave.manage');
        Route::put('/{id}', [LeaveController::class, 'updateType'])->middleware('permission:leave.manage');
        Route::delete('/{id}', [LeaveController::class, 'destroyType'])->middleware('permission:leave.manage');
    });

    /*
    |----------------------------------------------------------------------
    | Leave Policy Administration (HR)
    |----------------------------------------------------------------------
    |
    | Entitlement tiers, work patterns, public holidays and policy settings.
    | Everything that writes is gated on leave.manage — these values decide how
    | many days every employee is owed, so they are administrator-only.
    |
    | Reads are gated on leave.view so the apply form can show the holiday
    | calendar and explain a day breakdown without granting write access.
    |
    */
    Route::prefix('leave-policy')->group(function () {
        // Public holidays
        Route::get('/holidays', [LeavePolicyController::class, 'holidays'])->middleware('permission:leave.view,leave.request,leave.manage');
        Route::post('/holidays', [LeavePolicyController::class, 'storeHoliday'])->middleware('permission:leave.manage');
        Route::put('/holidays/{id}', [LeavePolicyController::class, 'updateHoliday'])->middleware('permission:leave.manage');
        Route::delete('/holidays/{id}', [LeavePolicyController::class, 'destroyHoliday'])->middleware('permission:leave.manage');

        // Work patterns
        Route::get('/work-patterns', [LeavePolicyController::class, 'workPatterns'])->middleware('permission:leave.view,leave.manage');
        Route::post('/work-patterns', [LeavePolicyController::class, 'storeWorkPattern'])->middleware('permission:leave.manage');
        Route::put('/work-patterns/{id}', [LeavePolicyController::class, 'updateWorkPattern'])->middleware('permission:leave.manage');

        // Entitlement tiers
        Route::get('/entitlement-rules', [LeavePolicyController::class, 'entitlementRules'])->middleware('permission:leave.view,leave.manage');
        Route::post('/entitlement-rules', [LeavePolicyController::class, 'storeEntitlementRule'])->middleware('permission:leave.manage');
        Route::put('/entitlement-rules/{id}', [LeavePolicyController::class, 'updateEntitlementRule'])->middleware('permission:leave.manage');
        Route::delete('/entitlement-rules/{id}', [LeavePolicyController::class, 'destroyEntitlementRule'])->middleware('permission:leave.manage');
        Route::post('/entitlement-rules/confirm', [LeavePolicyController::class, 'confirmEntitlements'])->middleware('permission:leave.manage');

        // Policy settings
        Route::get('/settings', [LeavePolicyController::class, 'settings'])->middleware('permission:leave.manage');
        Route::put('/settings', [LeavePolicyController::class, 'updateSettings'])->middleware('permission:leave.manage');
    });

    /*
    |----------------------------------------------------------------------
    | Training (HR)
    |----------------------------------------------------------------------
    */
    Route::prefix('training')->group(function () {
        // Self-service (any requester)
        Route::get('/my', [TrainingController::class, 'my'])->middleware('permission:training.request');
        Route::post('/requests', [TrainingController::class, 'storeRequest'])->middleware('permission:training.request');

        // HR views
        Route::get('/overview', [TrainingController::class, 'overview'])->middleware('permission:training.view');
        Route::get('/records', [TrainingController::class, 'records'])->middleware('permission:training.view');
        Route::get('/requests', [TrainingController::class, 'requests'])->middleware('permission:training.view');

        // HR management
        Route::post('/records', [TrainingController::class, 'storeRecord'])->middleware('permission:training.manage');
        Route::put('/records/{id}', [TrainingController::class, 'updateRecord'])->middleware('permission:training.manage');
        Route::delete('/records/{id}', [TrainingController::class, 'destroyRecord'])->middleware('permission:training.manage');
        // Anyone can reach these; TrainingService decides per request (department manager / fallback Director).
        Route::post('/requests/{id}/approve', [TrainingController::class, 'approveRequest'])->middleware('permission:training.view,training.request');
        Route::post('/requests/{id}/reject', [TrainingController::class, 'rejectRequest'])->middleware('permission:training.view,training.request');
    });

    /*
    |----------------------------------------------------------------------
    | Calendar (HR) — in-app, Google-sync-ready
    |----------------------------------------------------------------------
    */
    Route::prefix('calendar')->group(function () {
        Route::get('/events', [CalendarController::class, 'index'])->middleware('permission:calendar.view');
        Route::get('/aggregate', [CalendarController::class, 'aggregate'])->middleware('permission:calendar.view');
        Route::post('/events', [CalendarController::class, 'store'])->middleware('permission:calendar.manage');
        Route::put('/events/{id}', [CalendarController::class, 'update'])->middleware('permission:calendar.manage');
        Route::delete('/events/{id}', [CalendarController::class, 'destroy'])->middleware('permission:calendar.manage');
        Route::get('/google/status', [CalendarController::class, 'googleStatus'])->middleware('permission:calendar.view');
        Route::get('/google/connect', [CalendarController::class, 'googleConnect'])->middleware('permission:calendar.manage');
        Route::get('/google/callback', [CalendarController::class, 'googleCallback'])->middleware('permission:calendar.manage');
        Route::post('/google/sync', [CalendarController::class, 'googleSync'])->middleware('permission:calendar.manage');
    });

    /*
    |----------------------------------------------------------------------
    | Asset Management — Vehicles, Inventory, Maintenance
    |----------------------------------------------------------------------
    */
    Route::prefix('vehicles')->group(function () {
        Route::get('/', [VehicleController::class, 'index'])->middleware('permission:assets.view');
        Route::post('/', [VehicleController::class, 'store'])->middleware('permission:assets.manage');
        Route::get('/{id}', [VehicleController::class, 'show'])->middleware('permission:assets.view');
        Route::put('/{id}', [VehicleController::class, 'update'])->middleware('permission:assets.manage');
        Route::delete('/{id}', [VehicleController::class, 'destroy'])->middleware('permission:assets.manage');
        Route::get('/{vehicle}/assignments', [VehicleController::class, 'assignments'])->middleware('permission:assets.view');
        Route::post('/{vehicle}/assignments', [VehicleController::class, 'assignProject'])->middleware('permission:assets.manage');
        Route::delete('/{vehicle}/assignments/{assignmentId}', [VehicleController::class, 'releaseProject'])->middleware('permission:assets.manage');
        Route::post('/{vehicle}/documents', [VehicleController::class, 'storeDocument'])->middleware('permission:assets.manage');
        Route::delete('/{vehicle}/documents/{document}', [VehicleController::class, 'destroyDocument'])->middleware('permission:assets.manage');
        Route::get('/{vehicle}/documents/{document}/download', [VehicleController::class, 'downloadDocument'])->middleware('permission:assets.view');
    });
    Route::get('assets/expiring', [VehicleController::class, 'expiring'])->middleware('permission:assets.view');
    Route::get('assets/usage-report', [AssetUsageReportController::class, 'index'])->middleware('permission:assets.view');
    Route::get('assets/usage-report/export', [AssetUsageReportController::class, 'export'])->middleware('permission:assets.view');
    Route::prefix('inventory')->group(function () {
        Route::get('categories', [InventoryController::class, 'categories'])->middleware('permission:inventory.view');
        Route::post('categories', [InventoryController::class, 'storeCategory'])->middleware('permission:inventory.manage');
        Route::put('categories/{id}', [InventoryController::class, 'updateCategory'])->middleware('permission:inventory.manage');
        Route::delete('categories/{id}', [InventoryController::class, 'destroyCategory'])->middleware('permission:inventory.manage');
        Route::get('items/low-stock', [InventoryController::class, 'lowStock'])->middleware('permission:inventory.view');
        Route::get('items', [InventoryController::class, 'items'])->middleware('permission:inventory.view');
        Route::post('items', [InventoryController::class, 'storeItem'])->middleware('permission:inventory.manage');
        Route::get('items/{id}', [InventoryController::class, 'showItem'])->middleware('permission:inventory.view');
        Route::put('items/{id}', [InventoryController::class, 'updateItem'])->middleware('permission:inventory.manage');
        Route::delete('items/{id}', [InventoryController::class, 'destroyItem'])->middleware('permission:inventory.manage');
        Route::get('items/{item}/transactions', [InventoryController::class, 'transactions'])->middleware('permission:inventory.view');
        Route::post('items/{item}/transactions', [InventoryController::class, 'storeTransaction'])->middleware('permission:inventory.manage');
    });
    Route::prefix('maintenance')->group(function () {
        Route::get('upcoming', [MaintenanceController::class, 'upcoming'])->middleware('permission:maintenance.view');
        Route::get('/', [MaintenanceController::class, 'index'])->middleware('permission:maintenance.view');
        Route::post('/', [MaintenanceController::class, 'store'])->middleware('permission:maintenance.manage');
        Route::get('/{id}', [MaintenanceController::class, 'show'])->middleware('permission:maintenance.view');
        Route::put('/{id}', [MaintenanceController::class, 'update'])->middleware('permission:maintenance.manage');
        Route::delete('/{id}', [MaintenanceController::class, 'destroy'])->middleware('permission:maintenance.manage');
    });

    /*
    |----------------------------------------------------------------------
    | Meeting Minutes
    |----------------------------------------------------------------------
    */
    Route::prefix('meetings')->group(function () {
        Route::get('/employees', [MeetingController::class, 'employees'])->middleware('permission:meetings.view');
        Route::get('/files/{fileId}/download', [MeetingController::class, 'downloadFile'])->middleware('permission:meetings.view');
        Route::get('/', [MeetingController::class, 'index'])->middleware('permission:meetings.view');
        Route::post('/', [MeetingController::class, 'store'])->middleware('permission:meetings.create');
        Route::get('/{id}', [MeetingController::class, 'show'])->middleware('permission:meetings.view');
        Route::put('/{id}', [MeetingController::class, 'update'])->middleware('permission:meetings.manage');
        Route::delete('/{id}', [MeetingController::class, 'destroy'])->middleware('permission:meetings.manage');
        Route::post('/{id}/files', [MeetingController::class, 'storeFiles'])->middleware('permission:meetings.manage');
    });

    /*
    |----------------------------------------------------------------------
    | Documents library (global) — Company Documents + Drawings
    |----------------------------------------------------------------------
    */
    Route::prefix('documents')->group(function () {
        Route::get('/', [CompanyDocumentController::class, 'index'])->middleware('permission:documents.view');
        Route::post('/', [CompanyDocumentController::class, 'store'])->middleware('permission:documents.upload');
        Route::get('/{id}', [CompanyDocumentController::class, 'show'])->middleware('permission:documents.view');
        Route::put('/{id}', [CompanyDocumentController::class, 'update'])->middleware('permission:documents.manage');
        Route::delete('/{id}', [CompanyDocumentController::class, 'destroy'])->middleware('permission:documents.manage');
        Route::get('/{id}/download', [CompanyDocumentController::class, 'download'])->middleware('permission:documents.view');
    });
    Route::prefix('drawings')->group(function () {
        Route::get('/', [DrawingController::class, 'index'])->middleware('permission:drawings.view');
        Route::post('/', [DrawingController::class, 'store'])->middleware('permission:drawings.upload');
        Route::get('/{id}', [DrawingController::class, 'show'])->middleware('permission:drawings.view');
        Route::put('/{id}', [DrawingController::class, 'update'])->middleware('permission:drawings.manage');
        Route::delete('/{id}', [DrawingController::class, 'destroy'])->middleware('permission:drawings.manage');
        Route::get('/{id}/download', [DrawingController::class, 'download'])->middleware('permission:drawings.view');
    });

    /*
    |--------------------------------------------------------------------------
    | QA/QC Records — Inspections, NCRs, Material Tests, Quality Audits
    |--------------------------------------------------------------------------
    */
    Route::prefix('qc-records')->group(function () {
        Route::get('/', [QcController::class, 'index'])->middleware('permission:qc.view');
        Route::post('/', [QcController::class, 'store'])->middleware('permission:qc.manage');
        Route::get('/{id}', [QcController::class, 'show'])->middleware('permission:qc.view');
        Route::put('/{id}', [QcController::class, 'update'])->middleware('permission:qc.manage');
        Route::delete('/{id}', [QcController::class, 'destroy'])->middleware('permission:qc.manage');
    });
});
