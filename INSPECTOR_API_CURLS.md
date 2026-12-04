# Inspector / Staff inspection API cURLs

All endpoints use `{{base_url_live}}/api`. Import each block directly into Postman.
Replace `{{token}}`, `{{inspection_id}}`, and numeric entity IDs with real values.

## 1. Get equipment audit templates

This returns the complete JSON stored in
`resources/data/equipement_audit_rype(template).json`. Use a template's `id`
as `audit_type` when assigning an inspection.

```bash
curl --location '{{base_url_live}}/api/equipment-audit-types' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{token}}'
```

## 2. Assign inspection visit (admin)

`audit_type` is the template ID, not its display name.

```bash
curl --location '{{base_url_live}}/api/admin/inspections/assign' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer {{token}}' \
  --data '{
    "audit_type": "1",
    "customer_id": 6,
    "site_id": 5,
    "equipment_id": 2,
    "inspector_id": 6,
    "scheduled_at": "2026-12-03 10:00:00",
    "notes": "Check load test certificate and safety devices"
  }'
```

Allowed IDs:

- `1` - Tower Crane / Luffing Crane
- `2` - Passenger / Material Hoist
- `3` - Rope Suspended Platform / Cradles

## 3. Today's visit count (inspector)

```bash
curl --location '{{base_url_live}}/api/inspections/today-count' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{token}}'
```

## 4. My assigned inspections

Optional filters: `q`, `status=pending|in_progress|completed`, `today=1`,
`date_from`, `date_to`, `per_page`, and `page`. Use `today=1` to return only
inspections scheduled for the current application date.

```bash
curl --location '{{base_url_live}}/api/inspections/assigned?status=pending&per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{token}}'
```

Today's pending assignments:

```bash
curl --location '{{base_url_live}}/api/inspections/assigned?status=pending&today=1&per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{token}}'
```

## 5. Assigned inspection details

```bash
curl --location '{{base_url_live}}/api/assigned-sites/{{inspection_id}}' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{token}}'
```

## 6. Start inspection

This marks the assignment `in_progress` from any existing status and returns
both the assignment and its complete audit template. An optional JSON draft can be sent in
`inspection_data`.

```bash
curl --location --request POST '{{base_url_live}}/api/inspections/{{inspection_id}}/start' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer {{token}}' \
  --data '{
    "inspection_data": {
      "identification_fields": {},
      "checkpoints": {},
      "tests": {},
      "additional_info": {},
      "signatures": {}
    }
  }'
```

## 7. Complete tower-crane inspection

All form values are JSON and are stored in the database's JSON
`inspection_data` column. The keys are the codes returned by the selected
template.

```bash
curl --location '{{base_url_live}}/api/inspections/{{inspection_id}}/complete' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'Authorization: Bearer {{token}}' \
  --data '{
    "inspection_data": {
      "identification_fields": {
        "1.1": "ACE Cranes",
        "1.2": "TC-2026-019",
        "1.3": "MC 205 B",
        "1.4": "Luffing",
        "1.5": "5 Ton",
        "1.6": "18 mm",
        "1.7": "12 mm",
        "1.8": "10 Ton",
        "1.9": "Ground plus 22",
        "1.10": "82 m",
        "1.11": "14",
        "1.12": "2.5 m",
        "1.13": "Tower C",
        "1.14": "60 m",
        "2.1": "2025-06-15"
      },
      "checkpoints": {
        "3.1": "Ok",
        "3.2": "Ok",
        "3.3": "Ok",
        "3.4": "Ok",
        "3.5": "Ok",
        "3.6": "Ok",
        "3.7": "Ok",
        "3.8": "Ok",
        "3.9": "Ok",
        "3.10": "Ok",
        "3.11": "Ok",
        "3.12": "Yes",
        "3.13": "Yes",
        "3.14": "Ok",
        "3.15": "Ok",
        "3.16": "Ok",
        "3.17": "Ok",
        "3.18": "Ok",
        "3.19": "Ok",
        "3.20": "Ok",
        "3.21": "Ok",
        "3.22": "Ok",
        "3.23": "Ok",
        "3.24": "Ok",
        "3.25": "Ok",
        "3.26": "Ok",
        "3.27": "Ok",
        "3.28": "Ok",
        "3.29": "Yes"
      },
      "tests": {
        "test_selection": {
          "id": "load_test",
          "radius_distance_m": 20,
          "load_test_weight_kg": 4500
        }
      },
      "additional_info": {},
      "signatures": {
        "customer": {
          "name": "Rakesh Kumar",
          "designation": "Site Engineer",
          "phone": "9876543210",
          "signature": "data:image/png;base64,REPLACE_WITH_SIGNATURE_BASE64"
        },
        "inspector": {
          "name": "Rajesh Nair",
          "designation": "Certified Inspector",
          "signature": "data:image/png;base64,REPLACE_WITH_SIGNATURE_BASE64"
        }
      },
      "result": "FIT_FOR_USE"
    },
    "condition_status": "operational",
    "compliance_status": "approved",
    "observations": "All safety parameters checked and found satisfactory.",
    "notes": "Load test completed successfully."
  }'
```

The completion response includes `document_files`. Every equipment type gets an
inspection checklist. For audit type `2` (Passenger / Material Hoist), the dynamic
`form_11_certificate` is also generated and is used as the primary `report_url`.

## 8. Completed field inspections

Optional filters: `q`, `equipment_id`, `date_from`, `date_to`, `per_page`, and
`page`. When `equipment_id` is present, only completed inspections for that
equipment are returned. Without it, all completed inspections accessible to
the authenticated account are returned.

```bash
curl --location '{{base_url_live}}/api/inspections/completed?per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{token}}'
```

## 9. Existing compatibility endpoints

The previous routes remain available.

```bash
curl --location '{{base_url_live}}/api/assigned-sites?per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{token}}'
```

```bash
curl --location '{{base_url_live}}/api/history?per_page=15&page=1&equipment_id=3' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer {{token}}'
```

