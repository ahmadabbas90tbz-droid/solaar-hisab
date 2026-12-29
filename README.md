# Solaar Hisab — Rooftop Solar Sizing & Savings Estimator

![Solaar Hisab homepage](https://ahmadabbasportfolio.netlify.app/images/projects/solaar-hisab.webp)

Solar-energy web application for Pakistan that combines NASA POWER solar estimates with system sizing, payback/ROI calculations, and 3D roof previews.

## Features
- Location-based solar radiation estimates from the NASA POWER API
- Rooftop system sizing (panel count, capacity) based on roof area and usage
- Electricity savings, payback period, and ROI calculations
- 3D roof preview
- Admin panel for system rates/configuration

## Tech stack
PHP · MySQL · JavaScript · HTML/CSS · Bootstrap · NASA POWER API

## Setup
1. Copy `.env.example` to `.env` and fill in your database settings.
2. Create a MySQL database and run the SQL files in `database/migrations/`, or use `php bin/migrate.php`.
3. Create an admin user with `php bin/create_admin.php`.
4. Serve with Apache/XAMPP or the PHP built-in server and open `index.php`.

## Author

**Ahmad Abbas** — Full-stack web developer, Sahiwal, Pakistan
[Portfolio](https://ahmadabbasportfolio.netlify.app) · [LinkedIn](https://www.linkedin.com/in/ahmad-abbas-dev)
