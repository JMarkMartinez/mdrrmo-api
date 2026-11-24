# mdrrmo-api

PHP REST API for MDRRMO GIS and disaster incident management.

## Endpoints
- `POST /api/incidents/create.php` creates an incident report
- `GET /api/incidents/list.php` lists all incidents
- `GET /api/incidents/view.php?id=1` views one incident

## Setup
Set the `DATABASE_URL` environment variable to a PostgreSQL/PostGIS connection URL.
Deployed on Render.