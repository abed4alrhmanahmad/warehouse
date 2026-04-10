# Warehouse Management System

This repository contains a warehouse and branch operations system built primarily with PHP and SQL, plus a frontend workspace.

## Project Overview

The project includes:
- Warehouse operations pages and APIs (receiving, putaway, picking, lowering, loading, QC)
- Supplier and purchase order management
- Transfer and posting workflows
- SQL migration and integration scripts
- Additional application modules in separate folders

## Repository Structure

- `grad/`: main PHP backend pages, API endpoints, and SQL scripts
- `WarehouseAndBosSystem/`: additional backend modules and integrations
- `wms-frontend/`: frontend application workspace
- `database_integration_sql.sql`: integration database script
- `warehouseM.php`: root-level PHP entry file

## Requirements

- PHP 7.4+ (or newer)
- MySQL or MariaDB
- Web server (Apache, Nginx, or XAMPP/WAMP stack)

## Quick Setup

1. Clone the repository.
2. Create a MySQL database (for example: `warehouse_db`).
3. Import SQL files as needed:
   - `database_integration_sql.sql`
   - SQL files in `grad/` (for example `final.sql`, `update_posting_system.sql`)
4. Configure database connection files:
   - `grad/db_connect.php`
   - `grad/branch_connection.php`
5. Serve the project with your local web server and open the needed entry pages.

## Typical Entry Points

Examples in `grad/`:
- `index.php`
- `login.php`
- `receiving.php`
- `pick.php`
- `loader.php`

## Notes

- Some features depend on branch/database configuration and existing warehouse master data.
- Keep SQL scripts versioned and apply them in a controlled order in production.

## License

No license file is currently included. Add a `LICENSE` file if you want to define usage terms.
