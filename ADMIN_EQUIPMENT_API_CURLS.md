# Admin Equipment & Inspection APIs — Postman cURL

Base URL used below: `http://localhost/asta-engineering/public/api`

Replace `<TOKEN>`, `<SITE_ID>`, `<CUSTOMER_ID>`, `<EQUIPMENT_ID>`, `<STAFF_ID>`, and `<INSPECTION_ID>` with values returned by the earlier APIs. Every protected request requires the admin Bearer token.

## 0. Admin login (get Bearer token)

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/admin/auth/login' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "login": "admin@example.com",
    "password": "Password123"
  }'
```

Copy `data.token` from the response.

## 1. Add equipment (emails the site owner)

`equipment_code` is optional. If omitted, the server generates a value such as `AE-EQ-0001`. The site email is used first; otherwise the customer email is used.

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/admin/equipment' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer <TOKEN>' \
  --data-raw '{
    "site_id": <SITE_ID>,
    "name": "Rotary Screw Compressor",
    "model": "GA75",
    "serial_number": "RSC-9921-2023",
    "manufacturer": "Atlas Copco India",
    "short_name": "RSC",
    "equipment_code": "AE-EQ-1042",
    "rated_capacity": "75 kW / 100 HP",
    "swl_capacity": "8.5 bar",
    "installed_at": "2023-01-12",
    "next_inspection_at": "2026-12-25",
    "condition_status": "operational",
    "description": "Air cooled rotary screw compressor",
    "remarks": "Installed in compressor bay",
    "status": "active"
  }'
```

## 2. Equipment listing

Optional query parameters: `q`, `site_id`, `customer_id`, `condition_status` (`operational`, `maintenance`, `critical`), `status` (`active`, `inactive`), and `per_page`.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/equipment?condition_status=operational&per_page=15' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer <TOKEN>'
```

## 3. Get equipment by ID

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/equipment/<EQUIPMENT_ID>' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer <TOKEN>'
```

## 4. Update equipment (emails the site owner)

Only send fields that need to change.

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/admin/equipment/<EQUIPMENT_ID>' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer <TOKEN>' \
  --data-raw '{
    "model": "GA75 V2",
    "condition_status": "maintenance",
    "next_inspection_at": "2027-01-10",
    "remarks": "Preventive maintenance required"
  }'
```

## 5. Delete equipment

```bash
curl --request DELETE 'http://localhost/asta-engineering/public/api/admin/equipment/<EQUIPMENT_ID>' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer <TOKEN>'
```

## 6. Equipment inspection history

Optional query parameters: `status` (`pending`, `in_progress`, `completed`, `cancelled`) and `per_page`.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/equipment/<EQUIPMENT_ID>/inspection-history?per_page=15' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer <TOKEN>'
```

## 7. Get inspection history/detail by ID

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/inspections/<INSPECTION_ID>' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer <TOKEN>'
```

## 8. Reschedule inspection (emails assigned inspector/staff)

The inspection must not already be completed, and `scheduled_at` must be in the future.

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/admin/inspections/<INSPECTION_ID>/reschedule' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer <TOKEN>' \
  --data-raw '{
    "scheduled_at": "2026-12-07 10:30:00",
    "reason": "Plant maintenance shutdown schedule",
    "remarks": "Coordinate with the plant owner before arrival"
  }'
```

## 9. Report details (includes `report_url`)

This returns HTTP 404 until the inspector completes the inspection and the report is generated.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/inspection-reports/<INSPECTION_ID>' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer <TOKEN>'
```

## 10. Assign inspection visit

`customer_id` is accepted for UI validation and must own the selected site. `equipment_id` must belong to that site.

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/admin/inspections/assign' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer <TOKEN>' \
  --data-raw '{
    "audit_type": "1",
    "customer_id": <CUSTOMER_ID>,
    "site_id": <SITE_ID>,
    "equipment_id": <EQUIPMENT_ID>,
    "inspector_id": <STAFF_ID>,
    "scheduled_at": "2026-12-03 10:00:00",
    "notes": "Check load test certificate and safety devices"
  }'
```

Allowed audit template IDs are `1` (Tower Crane / Luffing Crane), `2`
(Passenger / Material Hoist), and `3` (Rope Suspended Platform / Cradles).
The returned `data.id` is the `<INSPECTION_ID>` used by history, detail,
reschedule, completion, and report APIs. The response also returns the stored
`data.equipment_id` and `data.equipment` object.

## 11. Get inspection reports (each item includes `report_url`)

Optional query parameters: `q`, `equipment_id`, and `per_page`.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/inspection-reports?equipment_id=<EQUIPMENT_ID>&per_page=15' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer <TOKEN>'
```

## 12. Activate or deactivate a site

Deactivate:

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/admin/sites/<SITE_ID>/status' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer <TOKEN>' \
  --data-raw '{
    "status": "inactive"
  }'
```

Activate:

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/admin/sites/<SITE_ID>/status' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer <TOKEN>' \
  --data-raw '{
    "status": "active"
  }'
```

## Inspector step: complete inspection and generate report

Use the inspector/staff login token. Completing the inspection generates the PDF and returns `report_number`, `report_path`, `report_size`, and `report_url` immediately.

Get the inspector token using the staff email/mobile and password:

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/auth/login' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "login": "rohan@example.com",
    "password": "rohaninspector@123"
  }'
```

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/inspections/<INSPECTION_ID>/status' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer <INSPECTOR_TOKEN>' \
  --data-raw '{
    "status": "completed",
    "condition_status": "operational",
    "observations": "Safety valves tested and all operating parameters passed.",
    "compliance_status": "approved",
    "notes": "Annual statutory inspection completed"
  }'
```

Allowed `condition_status`: `operational`, `maintenance`, `critical`.

Allowed `compliance_status`: `compliant`, `approved`, `conditional`, `non_compliant`.
