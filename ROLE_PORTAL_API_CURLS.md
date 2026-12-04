# Role portal API cURL collection

Base URL used below:

```text
http://localhost/asta-engineering/public/api
```

Import each cURL into Postman. Replace `STAFF_TOKEN`, `CUSTOMER_TOKEN`, and
`ADMIN_TOKEN` with the `data.token` returned by the matching login request.
Replace numeric IDs with IDs returned by the list APIs.

## Authentication

### Staff / officer / inspector login

`account_type` accepts `officer`, `inspector`, or `staff`.

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/auth/login' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "id": "AE-OFF-018",
    "password": "rajeshnair@123",
    "account_type": "officer"
  }'
```

### Customer login

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/auth/login' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "email": "suresh.kulkarni@tatasteel.com",
    "password": "tatasteelsystems@123",
    "account_type": "customer"
  }'
```

### Admin login

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/auth/login' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "email": "admin@astaengineering.com",
    "password": "Password123",
    "account_type": "admin"
  }'
```

## Staff / officer / inspector APIs

### Dashboard counts, next visit, assignments, and recent reports

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/dashboard/counts' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer STAFF_TOKEN'
```

The response contains exact `counts.completed`, `counts.pending`, and
`counts.in_progress` totals, plus `counts.todays_visits`,
`counts.completed_this_month`, `counts.upcoming_next_7_days`, `next_visit`,
`recent_assignments`, and `recent_reports`. `next_visit` is an array containing
only pending/in-progress visits ordered by `scheduled_at` (earliest first).
`recent_reports` contains the five newest completed inspections and uses the same
item structure as `GET /api/history`. All records are scoped to the logged-in
inspector. Existing count keys remain present for backward compatibility.

### Assigned inspection sites

Optional filters: `q`, `status=pending|in_progress`, `date_from=YYYY-MM-DD`,
`date_to=YYYY-MM-DD`, `per_page`, and `page`.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/assigned-sites?status=pending&per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer STAFF_TOKEN'
```

### Assigned inspection site details

Use the inspection assignment `id` returned by `GET /assigned-sites`.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/assigned-sites/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer STAFF_TOKEN'
```

### Completed inspection history

Optional filters: `q`, `date_from=YYYY-MM-DD`, `date_to=YYYY-MM-DD`, `per_page`,
and `page`.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/history?per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer STAFF_TOKEN'
```

### Staff notifications

Set `unread_only=1` to return only unread notifications.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/notifications?unread_only=0&per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer STAFF_TOKEN'
```

## Customer APIs

### Dashboard counts, upcoming inspections, and recent reports

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/dashboard/counts' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer CUSTOMER_TOKEN'
```

The response contains site/equipment counts, operational and maintenance
equipment, critical alerts, `upcoming_inspections`, and `recent_reports`.
`recent_reports` contains the five newest completed inspections, uses the same
item structure as `GET /api/history`, and is scoped to the logged-in customer.

### My sites

Optional filters: `q`, `per_page`, and `page`.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/my-sites?per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer CUSTOMER_TOKEN'
```

### My site details

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/my-sites/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer CUSTOMER_TOKEN'
```

### Customer notifications

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/notifications?unread_only=0&per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer CUSTOMER_TOKEN'
```

## Admin: all sites for one customer

The paginated response shape matches `GET /admin/sites`.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/customers/1/sites?per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer ADMIN_TOKEN'
```

## Existing notification actions (all authenticated roles)

### Notification details

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/notifications/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer STAFF_TOKEN'
```

### Mark one notification read

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/notifications/1/read' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer STAFF_TOKEN'
```

### Mark all notifications read

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/notifications/read-all' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer STAFF_TOKEN'
```
