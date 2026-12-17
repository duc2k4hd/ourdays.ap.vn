<?php

declare(strict_types=1);

use App\Core\Router;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\SystemFeaturesController;
use App\Modules\Auth\AuthController;
use App\Modules\Content\ContentController;
use App\Modules\Expansion\ExpansionController;
use App\Modules\Life\LifeController;
use App\Modules\Life\WeddingController;
use App\Modules\Media\MediaController;
use App\Modules\Place\PlaceController;
use App\Modules\Plan\PlanningController;
use App\Modules\Reminder\ReminderAndAutomationController;
use App\Modules\User\ProfileController;
use App\Modules\Workspace\ShareController;
use App\Modules\Workspace\WorkspaceController;

return static function (Router $router): void {
    // Public routes
    $router->get('/', [HomeController::class, 'index']);
    $router->get('/health', [HomeController::class, 'health']);
    $router->get('/privacy', [HomeController::class, 'privacy']);
    $router->get('/terms', [HomeController::class, 'terms']);

    // Public Share Links (không cần đăng nhập, thu hồi bất cứ lúc nào)
    $router->get('/s/{token}', [ShareController::class, 'viewPublic'], ['rate:api']);
    $router->get('/s/{token}/media/{mediaId}', [ShareController::class, 'servePublicMedia'], ['rate:api']);

    // Google OAuth 2.0 + OIDC routes
    $router->get('/login', [AuthController::class, 'showLogin'], ['rate:auth']);
    $router->get('/auth/google', [AuthController::class, 'redirectToGoogle'], ['rate:auth']);
    $router->get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'], ['rate:auth']);
    $router->post('/logout', [AuthController::class, 'logout']);

    // Authenticated routes (kèm Workspace Context)
    $router->group('', ['auth', 'workspace'], static function (Router $r): void {
        $r->get('/dashboard', [HomeController::class, 'dashboard'], [], 'dashboard');
        $r->get('/today', [ReminderAndAutomationController::class, 'today'], [], 'today.index');
        $r->get('/upcoming', [ReminderAndAutomationController::class, 'upcoming'], [], 'upcoming.index');

        // Smart Reminders & Automations
        $r->get('/reminders', [ReminderAndAutomationController::class, 'reminders'], [], 'reminders.index');
        $r->post('/reminders', [ReminderAndAutomationController::class, 'storeReminder'], [], 'reminders.store');
        $r->post('/reminders/{id}/snooze', [ReminderAndAutomationController::class, 'snoozeReminder'], [], 'reminders.snooze');
        $r->post('/reminders/{id}/done', [ReminderAndAutomationController::class, 'doneReminder'], [], 'reminders.done');

        $r->get('/automations', [ReminderAndAutomationController::class, 'automations'], [], 'automations.index');
        $r->post('/automations', [ReminderAndAutomationController::class, 'storeAutomation'], [], 'automations.store');

        // Expansion Modules (100% English lowercase kebab-case)
        $r->get('/inbox', [ExpansionController::class, 'inbox'], [], 'inbox.index');
        $r->post('/inbox', [ExpansionController::class, 'storeInbox'], [], 'inbox.store');
        $r->post('/inbox/{id}/convert', [ExpansionController::class, 'convertInbox'], [], 'inbox.convert');
        $r->get('/timeline', [ExpansionController::class, 'timeline'], [], 'timeline.index');
        $r->get('/insights', [ExpansionController::class, 'insights'], [], 'insights.index');
        $r->get('/habits', [ExpansionController::class, 'habits'], [], 'habits.index');
        $r->post('/habits', [ExpansionController::class, 'storeHabit'], [], 'habits.store');
        $r->get('/goals', [ExpansionController::class, 'goals'], [], 'goals.index');
        $r->post('/goals', [ExpansionController::class, 'storeGoal'], [], 'goals.store');
        $r->get('/milestones', [ExpansionController::class, 'milestones'], [], 'milestones.index');
        $r->post('/milestones', [ExpansionController::class, 'storeMilestone'], [], 'milestones.store');
        $r->get('/important-dates', [ExpansionController::class, 'importantDates'], [], 'important_dates.index');
        $r->post('/important-dates', [ExpansionController::class, 'storeImportantDate'], [], 'important_dates.store');
        $r->get('/saved-links', [ExpansionController::class, 'savedLinks'], [], 'saved_links.index');
        $r->post('/saved-links', [ExpansionController::class, 'storeSavedLink'], [], 'saved_links.store');
        $r->get('/ideas', [ExpansionController::class, 'ideas'], [], 'ideas.index');
        $r->post('/ideas', [ExpansionController::class, 'storeIdea'], [], 'ideas.store');
        $r->get('/settings/modules', [ExpansionController::class, 'modulesSettings'], [], 'settings.modules');
        $r->post('/settings/modules', [ExpansionController::class, 'updateModules'], [], 'settings.modules.update');

        // Private Media Delivery & Permanent Deletion (xác thực + kiểm tra quyền tài nguyên cha)
        $r->get('/media/{id}', [MediaController::class, 'serve']);
        $r->post('/media/{id}/delete', [MediaController::class, 'delete']);

        // Places (Module Địa điểm — route tĩnh đăng ký trước dynamic)
        $r->get('/places', [PlaceController::class, 'index']);
        $r->get('/places/create', [PlaceController::class, 'create']);
        $r->post('/places', [PlaceController::class, 'store']);
        $r->get('/places/map', [PlaceController::class, 'map']);
        $r->get('/places/{id}', [PlaceController::class, 'show']);
        $r->get('/places/{id}/edit', [PlaceController::class, 'edit']);
        $r->post('/places/{id}', [PlaceController::class, 'update']);
        $r->post('/places/{id}/delete', [PlaceController::class, 'delete']);
        $r->post('/places/{id}/visits', [PlaceController::class, 'addVisit']);
        $r->post('/places/{id}/photos', [PlaceController::class, 'uploadPhoto']);

        // Contacts, Birthdays, Anniversaries, Calendar & Notifications
        $r->get('/contacts', [LifeController::class, 'contacts']);
        $r->post('/contacts', [LifeController::class, 'storeContact']);
        $r->get('/birthdays', [LifeController::class, 'birthdays']);
        $r->post('/birthdays', [LifeController::class, 'storeBirthday']);
        $r->get('/anniversaries', [LifeController::class, 'anniversaries']);
        $r->post('/anniversaries', [LifeController::class, 'storeAnniversary']);

        // Weddings (Sổ Đám cưới: Đã mời mình & Sẽ mời cưới)
        $r->get('/weddings', [WeddingController::class, 'index']);
        $r->post('/weddings', [WeddingController::class, 'store']);
        $r->post('/weddings/{id}/status', [WeddingController::class, 'updateStatus']);
        $r->post('/weddings/{id}/copy-invite', [WeddingController::class, 'copyToWillInvite']);
        $r->post('/weddings/{id}/delete', [WeddingController::class, 'delete']);
        $r->get('/calendar', [LifeController::class, 'calendar']);
        $r->post('/calendar/events', [LifeController::class, 'storeEvent']);
        $r->get('/calendar/export.ics', [LifeController::class, 'exportIcs']);
        $r->get('/notifications', [LifeController::class, 'notifications']);
        $r->post('/notifications/read-all', [LifeController::class, 'markAllNotificationsRead']);

        // Plans, Tasks & Expenses
        $r->get('/plans', [PlanningController::class, 'plans']);
        $r->post('/plans', [PlanningController::class, 'storePlan']);
        $r->get('/plans/{id}', [PlanningController::class, 'showPlan']);
        $r->post('/plans/{id}/itinerary', [PlanningController::class, 'addItinerary']);
        $r->post('/plans/{id}/members', [PlanningController::class, 'addMember']);
        $r->post('/plans/{id}/rsvp', [PlanningController::class, 'updateRsvp']);
        $r->get('/tasks', [PlanningController::class, 'tasks']);
        $r->post('/tasks', [PlanningController::class, 'storeTask']);
        $r->post('/tasks/{id}/toggle', [PlanningController::class, 'toggleTask']);
        $r->get('/expenses', [PlanningController::class, 'expenses']);
        $r->post('/expenses', [PlanningController::class, 'storeExpense']);

        // Memories, Notes, Wishlists, Gifts & Collections
        $r->get('/memories', [ContentController::class, 'memories']);
        $r->post('/memories', [ContentController::class, 'storeMemory']);
        $r->get('/memories/{id}', [ContentController::class, 'showMemory']);
        $r->post('/memories/{id}/media', [ContentController::class, 'uploadMemoryMedia']);

        // Resource Sharing & Public Links (Địa điểm, Kế hoạch đi chơi, Kỷ niệm)
        $r->post('/share/resource/{id}/public-link', [ShareController::class, 'createPublicLink']);
        $r->post('/share/resource/{id}/public-link/revoke', [ShareController::class, 'revokePublicLink']);
        $r->post('/share/resource/{id}/visibility', [ShareController::class, 'updateVisibility']);
        $r->post('/share/resource/{id}/users', [ShareController::class, 'addUser']);
        $r->post('/share/resource/{id}/users/{userId}/revoke', [ShareController::class, 'revokeUser']);
        $r->get('/notes', [ContentController::class, 'notes']);
        $r->post('/notes', [ContentController::class, 'storeNote']);
        $r->post('/notes/upload-image', [ContentController::class, 'uploadNoteImage']);
        $r->get('/notes/{id}', [ContentController::class, 'showNote']);
        $r->post('/notes/{id}', [ContentController::class, 'updateNote']);
        $r->get('/wishlists', [ContentController::class, 'wishlists']);
        $r->post('/wishlists', [ContentController::class, 'storeWishlist']);
        $r->post('/wishlists/{id}/convert-to-plan', [ContentController::class, 'convertWishlist']);
        $r->get('/gifts', [ContentController::class, 'gifts']);
        $r->post('/gifts', [ContentController::class, 'storeGift']);
        $r->get('/collections', [ContentController::class, 'collections']);
        $r->post('/collections', [ContentController::class, 'storeCollection']);

        // Workspaces & Sharing
        $r->get('/workspaces', [WorkspaceController::class, 'index']);
        $r->post('/workspaces', [WorkspaceController::class, 'store']);
        $r->post('/workspaces/switch', [WorkspaceController::class, 'switchWorkspace']);
        $r->get('/workspaces/{id}/members', [WorkspaceController::class, 'members']);
        $r->post('/workspaces/{id}/invitations', [WorkspaceController::class, 'invite']);
        $r->get('/workspaces/{id}/settings', [WorkspaceController::class, 'settings']);
        $r->post('/workspaces/{id}/settings', [WorkspaceController::class, 'updateSettings']);

        $r->get('/invitations', [WorkspaceController::class, 'invitations']);
        $r->post('/invitations/{id}/accept', [WorkspaceController::class, 'acceptInvitation']);
        $r->post('/invitations/{id}/decline', [WorkspaceController::class, 'declineInvitation']);
        $r->get('/shared-with-me', [WorkspaceController::class, 'sharedWithMe']);

        // User Settings
        $r->get('/settings/profile', [ProfileController::class, 'showProfile']);
        $r->post('/settings/profile', [ProfileController::class, 'updateProfile']);

        $r->get('/settings/security', [ProfileController::class, 'showSecurity']);
        $r->post('/settings/security/sessions/revoke-others', [ProfileController::class, 'revokeOtherSessions']);
        $r->post('/settings/security/sessions/{id}/revoke', [ProfileController::class, 'revokeSession']);

        $r->get('/settings/appearance', [ProfileController::class, 'showAppearance']);
        $r->post('/settings/appearance', [ProfileController::class, 'updateAppearance']);
        $r->get('/settings/notifications', [ReminderAndAutomationController::class, 'notificationPreferences'], [], 'settings.notifications');
        $r->post('/settings/notifications', [ReminderAndAutomationController::class, 'updateNotificationPreferences'], [], 'settings.notifications.update');
        $r->get('/settings/data', [SystemFeaturesController::class, 'dataSettings']);
        $r->get('/settings/data/export', [SystemFeaturesController::class, 'exportData']);

        // Global Search & Trash
        $r->get('/search', [SystemFeaturesController::class, 'searchPage']);
        $r->get('/trash', [SystemFeaturesController::class, 'trashPage']);
        $r->post('/trash/{id}/restore', [SystemFeaturesController::class, 'restoreTrash']);
        $r->post('/trash/{id}/force-delete', [SystemFeaturesController::class, 'forceDeleteTrash']);
    });
};
