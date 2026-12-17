<?php

declare(strict_types=1);

use App\Contracts\CacheInterface;
use App\Contracts\EmailProviderInterface;
use App\Contracts\MapProviderInterface;
use App\Core\Application;
use App\Core\ArrayCache;
use App\Core\Config;
use App\Core\Container;
use App\Core\Database;
use App\Core\ExceptionHandler;
use App\Core\FileCache;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\SystemFeaturesController;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AuthMiddleware;
use App\Http\Middleware\CsrfMiddleware;
use App\Http\Middleware\RateLimitMiddleware;
use App\Http\Middleware\RequestIdMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\SessionMiddleware;
use App\Http\Middleware\WorkspaceContextMiddleware;
use App\Modules\Admin\AdminAuthorizationService;
use App\Modules\Admin\AdminController;
use App\Modules\Admin\AdminEmailController;
use App\Modules\Admin\AdminService;
use App\Modules\Auth\AuthController;
use App\Modules\Auth\AuthService;
use App\Modules\Auth\GoogleOidcClient;
use App\Modules\Auth\GoogleOidcClientInterface;
use App\Modules\Automation\AutomationService;
use App\Modules\Calendar\CalendarService;
use App\Modules\Content\ContentController;
use App\Modules\Content\ContentService;
use App\Modules\Email\DigestService;
use App\Modules\Email\EmailQueueService;
use App\Modules\Email\EmailSettingsService;
use App\Modules\Email\EmailTemplateService;
use App\Modules\Email\SmtpEmailProvider;
use App\Modules\Expansion\ExpansionController;
use App\Modules\Expansion\ExpansionService;
use App\Modules\Expense\ExpenseService;
use App\Modules\Life\LifeController;
use App\Modules\Life\LifeService;
use App\Modules\Life\WeddingController;
use App\Modules\Life\WeddingService;
use App\Modules\Media\MediaController;
use App\Modules\Media\MediaService;
use App\Modules\Notification\NotificationScheduler;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Place\ApiPlaceController;
use App\Modules\Place\LeafletMapProvider;
use App\Modules\Place\PlaceController;
use App\Modules\Place\PlaceRepository;
use App\Modules\Place\PlaceService;
use App\Modules\Plan\PlanNotificationScheduler;
use App\Modules\Plan\PlanService;
use App\Modules\Plan\PlanningController;
use App\Modules\Reminder\ReminderAndAutomationController;
use App\Modules\Reminder\SmartReminderService;
use App\Modules\Search\SearchService;
use App\Modules\Task\TaskService;
use App\Modules\Trash\TrashService;
use App\Modules\User\ApiMeController;
use App\Modules\User\DataExportService;
use App\Modules\User\ProfileController;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\ApiWorkspaceController;
use App\Modules\Workspace\InvitationService;
use App\Modules\Workspace\PublicShareService;
use App\Modules\Workspace\ResourceSharingService;
use App\Modules\Workspace\ShareController;
use App\Modules\Workspace\WorkspaceController;
use App\Modules\Workspace\WorkspaceRepository;
use App\Modules\Workspace\WorkspaceService;
use Dotenv\Dotenv;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Psr\Log\LoggerInterface;

return static function (string $rootDir, ?Database $overrideDb = null, ?CacheInterface $overrideCache = null, ?GoogleOidcClientInterface $overrideOidc = null, ?EmailProviderInterface $overrideEmailProvider = null): Application {
    if (is_file($rootDir . '/.env') && ($_ENV['APP_ENV'] ?? '') !== 'testing') {
        Dotenv::createImmutable($rootDir)->safeLoad();
    }

    $config = Config::loadFromDirectory($rootDir . '/config');
    date_default_timezone_set((string) $config->get('app.timezone', 'Asia/Ho_Chi_Minh'));

    $container = new Container();
    $container->instance(Config::class, $config);

    $container->singleton(LoggerInterface::class, static function () use ($rootDir, $config): LoggerInterface {
        $logger = new Logger('app');
        $logFile = $rootDir . '/storage/logs/app-' . gmdate('Y-m-d') . '.log';
        $level = $config->get('app.debug') ? Level::Debug : Level::Warning;
        $logger->pushHandler(new StreamHandler($logFile, $level));
        return $logger;
    });

    if ($overrideDb !== null) {
        $container->instance(Database::class, $overrideDb);
    } else {
        $container->singleton(Database::class, static fn (Container $c): Database => new Database((array) $c->get(Config::class)->get('database', [])));
    }

    if ($overrideCache !== null) {
        $container->instance(CacheInterface::class, $overrideCache);
    } else {
        $container->singleton(CacheInterface::class, static function (Container $c): CacheInterface {
            $cfg = $c->get(Config::class);
            if ($cfg->get('app.env') === 'testing') {
                return new ArrayCache();
            }
            return new FileCache((string) $cfg->get('security.cache.path'));
        });
    }

    $container->singleton(View::class, static fn (): View => new View($rootDir . '/resources/views'));
    $container->singleton(Session::class, static fn (Container $c): Session => new Session($c->get(Database::class), $c->get(Config::class)));
    $container->singleton(ExceptionHandler::class, static fn (Container $c): ExceptionHandler => new ExceptionHandler($c->get(Config::class), $c->get(View::class), $c->get(LoggerInterface::class)));

    // Repositories & Services
    $container->singleton(UserRepository::class, static fn (Container $c): UserRepository => new UserRepository($c->get(Database::class)));
    $container->singleton(AuditLogger::class, static fn (Container $c): AuditLogger => new AuditLogger($c->get(Database::class), $c->get(Config::class)));
    $container->singleton(AuthorizationService::class, static fn (Container $c): AuthorizationService => new AuthorizationService($c->get(Database::class)));
    $container->singleton(WorkspaceRepository::class, static fn (Container $c): WorkspaceRepository => new WorkspaceRepository($c->get(Database::class)));
    $container->singleton(WorkspaceService::class, static fn (Container $c): WorkspaceService => new WorkspaceService($c->get(Database::class), $c->get(WorkspaceRepository::class), $c->get(AuthorizationService::class), $c->get(AuditLogger::class)));
    $container->singleton(InvitationService::class, static fn (Container $c): InvitationService => new InvitationService($c->get(Database::class), $c->get(WorkspaceRepository::class), $c->get(AuthorizationService::class), $c->get(AuditLogger::class)));
    $container->singleton(ResourceSharingService::class, static fn (Container $c): ResourceSharingService => new ResourceSharingService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(AuditLogger::class)));
    $container->singleton(PublicShareService::class, static fn (Container $c): PublicShareService => new PublicShareService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(ResourceSharingService::class), $c->get(AuditLogger::class), $rootDir . '/storage/private'));
    $container->singleton(MediaService::class, static fn (Container $c): MediaService => new MediaService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(AuditLogger::class), $rootDir . '/storage/private'));
    $container->singleton(MapProviderInterface::class, static fn (): MapProviderInterface => new LeafletMapProvider());
    $container->singleton(PlaceRepository::class, static fn (Container $c): PlaceRepository => new PlaceRepository($c->get(Database::class)));
    $container->singleton(PlaceService::class, static fn (Container $c): PlaceService => new PlaceService($c->get(Database::class), $c->get(PlaceRepository::class), $c->get(AuthorizationService::class), $c->get(ResourceSharingService::class), $c->get(AuditLogger::class)));
    $container->singleton(LifeService::class, static fn (Container $c): LifeService => new LifeService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(ResourceSharingService::class), $c->get(AuditLogger::class)));
    $container->singleton(WeddingService::class, static fn (Container $c): WeddingService => new WeddingService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(ResourceSharingService::class), $c->get(AuditLogger::class)));
    $container->singleton(CalendarService::class, static fn (Container $c): CalendarService => new CalendarService($c->get(Database::class), $c->get(LifeService::class), $c->get(AuthorizationService::class), $c->get(ResourceSharingService::class), $c->get(AuditLogger::class)));
    $container->singleton(NotificationScheduler::class, static fn (Container $c): NotificationScheduler => new NotificationScheduler($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(UserRepository::class), $c->get(EmailQueueService::class), $c->get(Config::class)));
    $container->singleton(PlanService::class, static fn (Container $c): PlanService => new PlanService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(ResourceSharingService::class), $c->get(PlaceRepository::class), $c->get(AuditLogger::class), $c->get(PlaceService::class)));
    $container->singleton(PlanNotificationScheduler::class, static fn (Container $c): PlanNotificationScheduler => new PlanNotificationScheduler($c->get(Database::class), $c->get(EmailQueueService::class), $c->get(Config::class)));
    $container->singleton(TaskService::class, static fn (Container $c): TaskService => new TaskService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(ResourceSharingService::class), $c->get(AuditLogger::class)));
    $container->singleton(ExpenseService::class, static fn (Container $c): ExpenseService => new ExpenseService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(ResourceSharingService::class), $c->get(AuditLogger::class)));
    $container->singleton(ContentService::class, static fn (Container $c): ContentService => new ContentService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(ResourceSharingService::class), $c->get(PlanService::class), $c->get(AuditLogger::class)));
    $container->singleton(SearchService::class, static fn (Container $c): SearchService => new SearchService($c->get(Database::class)));
    $container->singleton(TrashService::class, static fn (Container $c): TrashService => new TrashService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(AuditLogger::class)));
    $container->singleton(DataExportService::class, static fn (Container $c): DataExportService => new DataExportService($c->get(Database::class), $c->get(AuditLogger::class)));
    $container->singleton(AdminAuthorizationService::class, static fn (Container $c): AdminAuthorizationService => new AdminAuthorizationService($c->get(Database::class)));
    $container->singleton(AdminService::class, static fn (Container $c): AdminService => new AdminService($c->get(Database::class), $c->get(AdminAuthorizationService::class), $c->get(Session::class), $c->get(AuditLogger::class)));

    if ($overrideEmailProvider !== null) {
        $container->instance(EmailProviderInterface::class, $overrideEmailProvider);
    } else {
        $container->singleton(EmailProviderInterface::class, static fn (Container $c): EmailProviderInterface => new SmtpEmailProvider($c->get(Config::class)));
    }
    $container->singleton(EmailTemplateService::class, static fn (Container $c): EmailTemplateService => new EmailTemplateService($c->get(Database::class), $c->get(Config::class)));
    $container->singleton(EmailSettingsService::class, static fn (Container $c): EmailSettingsService => new EmailSettingsService($c->get(Database::class), $c->get(Config::class), $c->get(EmailProviderInterface::class), $c->get(EmailTemplateService::class), $c->get(AuditLogger::class)));
    $container->singleton(EmailQueueService::class, static fn (Container $c): EmailQueueService => new EmailQueueService($c->get(Database::class), $c->get(EmailSettingsService::class), $c->get(EmailTemplateService::class), $c->get(EmailProviderInterface::class), $c->get(AuthorizationService::class), $c->get(UserRepository::class)));
    $container->singleton(AutomationService::class, static fn (Container $c): AutomationService => new AutomationService($c->get(Database::class), $c->get(EmailQueueService::class), $c->get(UserRepository::class)));
    $container->singleton(DigestService::class, static fn (Container $c): DigestService => new DigestService($c->get(Database::class), $c->get(EmailQueueService::class), $c->get(CalendarService::class), $c->get(LifeService::class), $c->get(TaskService::class), $c->get(Config::class)));
    $container->singleton(SmartReminderService::class, static fn (Container $c): SmartReminderService => new SmartReminderService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(EmailQueueService::class), $c->get(UserRepository::class), $c->get(Config::class)));
    $container->singleton(ExpansionService::class, static fn (Container $c): ExpansionService => new ExpansionService($c->get(Database::class), $c->get(AuthorizationService::class), $c->get(ResourceSharingService::class), $c->get(PlaceService::class), $c->get(TaskService::class), $c->get(PlanService::class), $c->get(ContentService::class)));

    if ($overrideOidc !== null) {
        $container->instance(GoogleOidcClientInterface::class, $overrideOidc);
    } else {
        $container->singleton(GoogleOidcClientInterface::class, static fn (Container $c): GoogleOidcClientInterface => new GoogleOidcClient($c->get(Config::class), $c->get(CacheInterface::class)));
    }

    $container->singleton(AuthService::class, static fn (Container $c): AuthService => new AuthService($c->get(Database::class), $c->get(UserRepository::class), $c->get(Session::class), $c->get(Config::class), $c->get(WorkspaceService::class)));

    // Middleware
    $container->singleton(RequestIdMiddleware::class, static fn (): RequestIdMiddleware => new RequestIdMiddleware());
    $container->singleton(SecurityHeadersMiddleware::class, static fn (Container $c): SecurityHeadersMiddleware => new SecurityHeadersMiddleware($c->get(Config::class), $c->get(View::class)));
    $container->singleton(SessionMiddleware::class, static fn (Container $c): SessionMiddleware => new SessionMiddleware($c->get(Session::class), $c->get(View::class)));
    $container->singleton(CsrfMiddleware::class, static fn (Container $c): CsrfMiddleware => new CsrfMiddleware($c->get(Session::class)));
    $container->singleton(RateLimitMiddleware::class, static fn (Container $c): RateLimitMiddleware => new RateLimitMiddleware($c->get(CacheInterface::class), $c->get(Config::class), $c->get(Session::class)));
    $container->singleton(AuthMiddleware::class, static fn (Container $c): AuthMiddleware => new AuthMiddleware($c->get(Session::class), $c->get(UserRepository::class), $c->get(View::class)));
    $container->singleton(WorkspaceContextMiddleware::class, static fn (Container $c): WorkspaceContextMiddleware => new WorkspaceContextMiddleware($c->get(Session::class), $c->get(WorkspaceRepository::class), $c->get(WorkspaceService::class), $c->get(View::class)));
    $container->singleton(AdminMiddleware::class, static fn (Container $c): AdminMiddleware => new AdminMiddleware($c->get(AdminAuthorizationService::class), $c->get(AuditLogger::class), $c->get(View::class)));

    // Controllers
    $container->bind(HomeController::class, static fn (Container $c): HomeController => new HomeController($c->get(Session::class), $c->get(View::class), $c->get(Config::class), $c->get(PlaceRepository::class), $c->get(LifeService::class), $c->get(CalendarService::class), $c->get(PlanService::class), $c->get(TaskService::class), $c->get(ContentService::class)));
    $container->bind(SystemFeaturesController::class, static fn (Container $c): SystemFeaturesController => new SystemFeaturesController($c->get(SearchService::class), $c->get(TrashService::class), $c->get(DataExportService::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class)));
    $container->bind(AuthController::class, static fn (Container $c): AuthController => new AuthController($c->get(GoogleOidcClientInterface::class), $c->get(AuthService::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class)));
    $container->bind(ProfileController::class, static fn (Container $c): ProfileController => new ProfileController($c->get(UserRepository::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class)));
    $container->bind(ApiMeController::class, static fn (Container $c): ApiMeController => new ApiMeController($c->get(UserRepository::class), $c->get(Session::class)));
    $container->bind(WorkspaceController::class, static fn (Container $c): WorkspaceController => new WorkspaceController($c->get(WorkspaceRepository::class), $c->get(WorkspaceService::class), $c->get(InvitationService::class), $c->get(AuthorizationService::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class)));
    $container->bind(ApiWorkspaceController::class, static fn (Container $c): ApiWorkspaceController => new ApiWorkspaceController($c->get(WorkspaceRepository::class), $c->get(WorkspaceService::class), $c->get(InvitationService::class), $c->get(AuthorizationService::class)));
    $container->bind(MediaController::class, static fn (Container $c): MediaController => new MediaController($c->get(MediaService::class), $c->get(Session::class)));
    $container->bind(PlaceController::class, static fn (Container $c): PlaceController => new PlaceController($c->get(PlaceRepository::class), $c->get(PlaceService::class), $c->get(MediaService::class), $c->get(AuthorizationService::class), $c->get(MapProviderInterface::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class), $c->get(PublicShareService::class)));
    $container->bind(ApiPlaceController::class, static fn (Container $c): ApiPlaceController => new ApiPlaceController($c->get(PlaceRepository::class), $c->get(PlaceService::class), $c->get(AuthorizationService::class)));
    $container->bind(LifeController::class, static fn (Container $c): LifeController => new LifeController($c->get(LifeService::class), $c->get(CalendarService::class), $c->get(NotificationScheduler::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class), $c->get(MediaService::class)));
    $container->bind(WeddingController::class, static fn (Container $c): WeddingController => new WeddingController($c->get(WeddingService::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class)));
    $container->bind(PlanningController::class, static fn (Container $c): PlanningController => new PlanningController($c->get(PlanService::class), $c->get(TaskService::class), $c->get(ExpenseService::class), $c->get(WorkspaceRepository::class), $c->get(AuthorizationService::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class), $c->get(PlaceRepository::class), $c->get(PublicShareService::class)));
    $container->bind(ContentController::class, static fn (Container $c): ContentController => new ContentController($c->get(ContentService::class), $c->get(WorkspaceRepository::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class), $c->get(AuthorizationService::class), $c->get(PublicShareService::class), $c->get(MediaService::class)));
    $container->bind(ShareController::class, static fn (Container $c): ShareController => new ShareController($c->get(PublicShareService::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class)));
    $container->bind(AdminController::class, static fn (Container $c): AdminController => new AdminController($c->get(AdminService::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class)));
    $container->bind(AdminEmailController::class, static fn (Container $c): AdminEmailController => new AdminEmailController($c->get(Database::class), $c->get(EmailSettingsService::class), $c->get(EmailTemplateService::class), $c->get(EmailProviderInterface::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class)));
    $container->bind(ReminderAndAutomationController::class, static fn (Container $c): ReminderAndAutomationController => new ReminderAndAutomationController($c->get(Database::class), $c->get(SmartReminderService::class), $c->get(AutomationService::class), $c->get(CalendarService::class), $c->get(LifeService::class), $c->get(TaskService::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class)));
    $container->bind(ExpansionController::class, static fn (Container $c): ExpansionController => new ExpansionController($c->get(ExpansionService::class), $c->get(Session::class), $c->get(View::class), $c->get(Config::class)));

    $router = new Router();
    (require $rootDir . '/routes/web.php')($router);
    (require $rootDir . '/routes/api.php')($router);
    (require $rootDir . '/routes/admin.php')($router);

    $app = new Application($container, $router);
    $app->setGlobalMiddleware([
        RequestIdMiddleware::class,
        SecurityHeadersMiddleware::class,
        SessionMiddleware::class,
        CsrfMiddleware::class,
    ]);
    $app->setMiddlewareAliases([
        'auth' => AuthMiddleware::class,
        'rate' => RateLimitMiddleware::class,
        'workspace' => WorkspaceContextMiddleware::class,
        'admin' => AdminMiddleware::class,
    ]);

    return $app;
};
