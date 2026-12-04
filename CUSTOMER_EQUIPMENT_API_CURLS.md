# QR code and customer equipment API cURLs

All URLs use `{{base_url_live}}/api`. Replace `{{admin_token}}`,
`{{customer_token}}`, `{{inspection_id}}`, `{{customer_id}}`,
`{{site_id}}`, `{{equipment_id}}`, and `{{report_id}}` with real values.

The paginated list endpoints return the matching total in `data.total`.

## 1. Complete inspection and generate QR code

The complete inspection endpoint automatically creates one unique QR code.
Its public PNG URL is returned as `data.qr_code_link`. The QR contains
`data.qr_verification_link`. Scanning it opens the public verification API
with the current inspection and all past/current inspections for that equipment.

```bash
curl --location '{{base_url_live}}/api/inspections/{{inspection_id}}/complete' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer {{inspector_token}}' \
  --data '{
    "inspection_data": {
      "identification_fields": {},
      "checkpoints": {},
      "tests": {},
      "additional_info": {},
      "signatures": {},
      "result": "FIT_FOR_USE"
    },
    "condition_status": "operational",
    "compliance_status": "approved",
    "observations": "All safety parameters checked and found satisfactory."
  }'
```

Relevant response fields:

```json
{
  "data": {
    "id": 1,
    "report_number": "AE-RPT-2026-0001",
    "report_url": "https://example.com/storage/inspection-documents/...",
    "qr_code_link": "https://example.com/storage/inspection-qr-codes/2026/12/ae-insp-0001-uuid.png",
    "qr_verification_link": "https://example.com/api/inspection-verification/uuid",
    "document_files": []
  }
}
```

## 2. Admin: sites belonging to one customer

Use `data.total` for the total number of matching sites.

```bash
curl --location '{{base_url_live}}/api/admin/sites?customer_id={{customer_id}}&per_page=100&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{admin_token}}'
```

## 3. Admin: equipment belonging to one site

Use `data.total` for the total number of matching equipment records.

```bash
curl --location '{{base_url_live}}/api/admin/equipment?site_id={{site_id}}&per_page=100&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{admin_token}}'
```

## 4. Customer login

```bash
curl --location '{{base_url_live}}/api/auth/login' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data '{
    "email": "customer@example.com",
    "password": "CustomerPassword123",
    "account_type": "customer"
  }'
```

Copy `data.token` from this response into `{{customer_token}}`.

## 5. Customer: equipment across all owned sites

Optional filters: `q`, `site_id`, `condition_status`, `per_page`, and
`page`. Each item includes its site, last inspection, next inspection, status,
and `audit_reports_count`.

```bash
curl --location '{{base_url_live}}/api/customer/equipment?per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{customer_token}}'
```

Example with filters:

```bash
curl --location '{{base_url_live}}/api/customer/equipment?site_id={{site_id}}&condition_status=operational&q=crane&per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{customer_token}}'
```

## 6. Customer: equipment details by ID

The response includes equipment specifications, site, latest completed
inspection, next scheduled inspection, and audit-report count.

```bash
curl --location '{{base_url_live}}/api/customer/equipment/{{equipment_id}}' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{customer_token}}'
```

## 7. Customer: audit reports for specific equipment

The list contains completed inspection records for the selected equipment. Its
pagination wrapper and each item use the same response structure as
`GET /api/history`. Use an item's numeric `id` or `report_number` with the
report-details endpoint.

```bash
curl --location '{{base_url_live}}/api/customer/equipment/{{equipment_id}}/reports?per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{customer_token}}'
```

## 8. Customer: report details by report ID

The response includes the inspection JSON, equipment, site, inspector,
`report_url`, `document_files`, `qr_code_link`, and
`qr_verification_link`.

```bash
curl --location '{{base_url_live}}/api/customer/reports/{{report_id}}' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{customer_token}}'
```

## 9. Support details

```bash
curl --location '{{base_url_live}}/api/support' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{customer_token}}'
```

A customer receives HTTP 404 when requesting equipment or a report belonging to
another customer.

## 10. Public QR scan / inspection verification

This endpoint requires no bearer token because the UUID in the QR is the
unguessable verification key. It returns `current_inspection`,
`inspection_history`, and `history_count`.

```bash
curl --location '{{base_url_live}}/api/inspection-verification/{{qr_token}}' \
  --header 'Accept: application/json'
```

## Required deployment commands

Run these once after deploying the changes:

```bash
php artisan migrate --force
php artisan storage:link
```

