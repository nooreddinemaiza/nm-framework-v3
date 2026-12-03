# Services Management API Implementation

## Overview

Transformed the NM Framework v3.0.1 services management from server-side form POST submissions to a JavaScript-driven API interface using Alpine.js and the SettingsClient pattern.

## Files Changed

### 1. API Controller (Already Implemented)
**File:** `src/App/Controllers/ServicesController.php` (from `routes/api.php`)

All API endpoints are already implemented:
- `GET /api/dashboard/services` - Lists services with pagination, filtering, and search
- `POST /api/dashboard/services/registry/sync` - Synchronizes the remote catalog
- `POST /api/dashboard/services/action` - Performs service actions (install, update, enable, disable, remove)
- `POST /api/dashboard/services/{id}/migrate` - Runs service migrations
- `POST /api/dashboard/services/{id}/rollback` - Rollbacks service migrations
- `GET /api/dashboard/services/{id}` - Shows single service details

### 2. JavaScript Client (Already Created)
**File:** `storage/assets/scripts/services-management.js`

Implements the `Alpine.store('services', {...})` with:
- `fetchServices()` - Fetches paginated services with filters
- `syncRegistry()` - Syncs the remote catalog
- `performAction()` - Executes service actions
- `migrateService()` / `rollbackService()` - Migration management
- `refreshService()` - Refreshes individual service data
- Pagination and filter state management

### 3. View Template (Just Updated)
**File:** `storage/templates/views/dashboard/services.view.php`

Features:
- Alpine.js store hydration from server data (services, pagination, search, registry status)
- x-pagination component with store mode integration
- Registry catalog section with sync button
- Status badges for services (active, inactive, pending, warning, etc.)
- Action menu dropdown component integration

### 4. Dashboard Layout (Script Added)
**File:** `storage/templates/views/dashboard.view.php`

Added script include: `@script('js', 'services-management.js')`

## Data Flow

1. Server (ServicesController::view) prepares data:
   ```php
   return new Response($this->factory->renderWithLayout('app', 'dashboard', [
       'services' => $services,
       'registry_services' => $registryServices,
       'registry_enabled' => $registryEnabled,
       'registry_last_sync' => $catalog->metadata()['last_successful_sync'] ?? null,
   ]));
   ```

2. JavaScript Alpine store hydrates from HTML data attributes:
   ```javascript
   Alpine.store('services').hydrate({
       services: JSON.parse(data.services || '[]'),
       pagination: JSON.parse(data.pagination || '...'),
       search: data.search || '',
       registry_enabled: data.registryEnabled === 'true',
       registry_last_sync: data.registryLastSync || null,
   });
   ```

3. Client fetches initial data and renders UI

## API Client Pattern (SettingsClient)

The implementation uses the established `window.SettingsClient` pattern:

```javascript
const client = () => window.SettingsClient;

// Usage
const result = await client().request(url, {
    params: { page: 1, status: 'enabled' },
    body: { service: 'id', action: 'install' },
});
```

Response format:
```json
{
    "success": true,
    "message": "Service installed successfully",
    "data": {
        "services": [...],
        "pagination": {
            "current_page": 1,
            "per_page": 15,
            "total": 25,
            "total_pages": 2
        }
    }
}
```

## Status Filter Options

- `all` - All services
- `installed` - Installed but not enabled
- `not_installed` - Available but not installed
- `enabled` - Installed and enabled
- `disabled` - Installed but disabled

## Components Used

### x-pagination
With store mode for Alpine.js integration:
```html
<x-pagination type="store" store="services"
    :storePageKey="'currentPage'"
    :storeLastPageKey="'totalPages'"
    :storeTotalKey="'pagination.total'"
    :storePerPageKey="'pagination.per_page'" />
```

### x-action-menu
Displays service actions in a dropdown:
```javascript
availableActions(service) {
    const actions = [];
    if (!service.installed) {
        actions.push({ value: 'install', label: 'Installer (désactivé)' });
    } else if (service.enabled && service.update_available) {
        actions.push({ value: 'update', label: 'Mettre à jour' });
    }
    // Add more actions...
    return actions;
}
```

### x-badge
Status badges with variants:
- `active` - Enabled (primary/emerald)
- `inactive` - Disabled or not installed (secondary/gray)
- `warning` - Update available
- `success` - Installed
- `danger` - Actions requiring confirmation

## Action Confirmation

Some actions require confirmation:
- **Remove** - "Supprimer les fichiers de ce service ? Cette action est irréversible."

## Toaster Notifications

Success/error notifications:
```javascript
client().notify('success', result.message ?? 'Action exécutée avec succès.');
client().notify('error', "Erreur lors de la récupération : " + e.message);
```

## Component Styling

Buttons use consistent Tailwind classes:
- Primary: `bg-indigo-600 hover:bg-indigo-700`
- Danger: `border-red-300 bg-red-50 text-red-700 hover:bg-red-100`
- Disabled: `opacity-60 cursor-not-allowed`

Cards: `rounded-2xl border border-gray-200 bg-white shadow-sm`
Registry services: `rounded-xl border border-gray-200 bg-gray-50/70`

## Testing Checklist

- [ ] Services list loads with correct pagination
- [ ] Status filters work (all, installed, not_installed, enabled, disabled)
- [ ] Search by service name/description works
- [ ] Install action works (service becomes installed but disabled)
- [ ] Enable action works (service becomes active)
- [ ] Update action works (service version updates)
- [ ] Disable action works (service becomes inactive)
- [ ] Remove action shows confirmation dialog
- [ ] Remove action after confirmation removes service files
- [ ] Migrations run correctly when service is enabled
- [ ] Registry sync works and updates catalog
- [ ] Pagination links navigate correctly
- [ ] Search persists across page changes
- [ ] Toaster notifications display correctly
- [ ] CSRF protection works on all actions

## Future Enhancements

- Export services list to CSV/Excel
- Bulk operations (multiple services at once)
- Service dependencies visualization
- Installation progress tracking
- Rollback to previous version