# NST Assets

Centralized IT asset and network inventory for nst pvt. ltd.

This is an independent application. It does not include or modify GLPI.

## Stack

- Laravel 13 API, PHP 8.5, Sanctum session authentication
- React, TypeScript, Tailwind CSS
- MySQL database `nst_assets`
- Local mail is written to the Laravel log

## Run locally

Backend:

```bash
cd backend
php artisan migrate --seed
php artisan serve
```

Frontend, in a second terminal:

```bash
cd frontend
npm install
npm run dev
```

Open http://localhost:5173

Local administrator, created by the seeder:

- Email: `admin@nstassets.com`
- Password: `NST@12345`

Change that password from the account page before this application is shared. Set `SEED_ADMIN_PASSWORD` in `backend/.env` before seeding any other environment.

## What to test in the browser

1. Sign in at http://localhost:5173 with `admin@nstassets.com` / `NST@12345`
2. Dashboard shows unit counts and recent assets
3. Assets list: search, View / Edit / Delete on each row
4. Add asset: fill classification → product → serial/network → location → warranty/purchase → save
5. After save, the view page shows Asset ID and QR (download / print)
6. Edit an asset, save again, confirm the Asset ID and QR stay the same
7. Same IP + same project + same product type + same location is rejected
8. Master lists (Projects, Categories, …): search, View / Edit / Delete, create then view
9. Users: create / view / edit; delete confirms on the row
10. Account: update profile and password
11. Resize to a phone width and confirm lists use cards and forms stack to one column

## Tests

```bash
cd backend
php artisan test
```
