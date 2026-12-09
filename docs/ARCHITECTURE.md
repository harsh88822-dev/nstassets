# NST Assets architecture

Independent Laravel and React inventory application. GLPI was reviewed as a reference and is not part of this codebase.

## Layout

- `backend/` Laravel 13 API
- `frontend/` Vite React application
- MySQL database `nst_assets`
- The Vite dev server proxies `/api` and `/sanctum` to Laravel so the browser uses one origin and a session cookie

## Identifiers

Not implemented in the foundation yet. The schema is ready:

- Asset ID `AST-YYYY-000001` identifies one physical unit and is never reused
- Product number `PRD-000001` identifies a product type
- QR reference `QR-` plus the asset ID
- A blank serial is stored as null. A provided serial is unique unless a super admin records an audited override in `serial_unique_key`

## Access

Roles: Super Admin, Admin, Manager, Technician, Viewer.

Permissions are module plus action: view, create, edit, delete, export, manage. The API checks them. Super Admin also bypasses location and project limits, which will be applied on asset queries in the asset phase.

## Queues

The database queue driver is the default because the PHP Redis extension is not installed. Redis itself is running and can replace the driver later.
