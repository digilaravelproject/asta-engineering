# ASTA Engineering mobile API cURL collection

Base URL:

```text
http://localhost/asta-engineering/public/api
```

Import any cURL block directly into Postman. After signup/login, replace
`PASTE_BEARER_TOKEN_HERE` with `data.token`. Replace numeric IDs with IDs returned
by the create/list APIs.

Admin signup, password login, shared login, and verified email-OTP login return
the same keys: `data.user`, `data.role`, `data.token`, and `data.token_type`.
OTP requests may be repeated immediately; only the newest unverified OTP works.

## 1. Shared login (Admin / Officer / Customer)

`account_type` accepts `admin`, `officer` (or `inspector`), and `customer`.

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

Officer login (the generated password for `Rajesh Nair` is `rajeshnair@123`):

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/auth/login' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "email": "rajesh.nair@astaengineering.in",
    "password": "rajeshnair@123",
    "account_type": "officer"
  }'
```

Customer login (the generated password for `Tata Steel Systems` is
`tatasteelsystems@123`):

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

You may use `id` instead of `email` for a phone number or officer employee code.

## 2. Admin signup

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/admin/auth/signup' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "name": "Vikramaditya Deshmukh",
    "enterprise_name": "Astha Engineering Solutions Pvt. Ltd.",
    "employee_license_code": "AE-ADM-024",
    "email": "vikram.admin@asthaengineering.in",
    "phone": "+919820012345",
    "password": "Password123",
    "password_confirmation": "Password123",
    "terms_accepted": true
  }'
```

## 3. States (all values come from the local `state` table)

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/states' \
  --header 'Accept: application/json'
```

Optional filters:

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/states?q=Maharashtra&type=S' \
  --header 'Accept: application/json'
```

To refresh the table later from the LGD source API:

```bash
php artisan states:sync
```

## 4. Staff / Inspector APIs

### Create staff

`role` is optional and defaults to `inspector`. `profile_image` is optional.
The API emails the username and generated password to the staff email.

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/admin/staff' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE' \
  --form 'full_name=Rajesh Nair' \
  --form 'employee_id=AE-OFF-098' \
  --form 'email=rajesh.nair@asthaengineering.in' \
  --form 'mobile_number=+919820144120' \
  --form 'certification=ISO 9001 Field Inspector Level 2' \
  --form 'role=inspector' \
  --form 'status=active'
```

### List staff

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/staff?role=inspector&status=active&per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

### Search staff

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/staff/search?q=AE-OFF-098&per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

### Staff details

The response includes `active_assignments_count` and `completed_audits_count`.

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/staff/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

### Update staff

Every update regenerates the password from the current full name, emails the
username/password, and revokes old login tokens.

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/admin/staff/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "full_name": "Rajesh Nair",
    "employee_id": "AE-OFF-098",
    "email": "rajesh.nair@asthaengineering.in",
    "mobile_number": "+919820144120",
    "certification": "ISO 9001 Field Inspector Level 2",
    "role": "inspector",
    "status": "active"
  }'
```

### Delete staff

```bash
curl --request DELETE 'http://localhost/asta-engineering/public/api/admin/staff/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

## 5. Customer APIs

### Create customer

The generated password uses the company name without spaces/symbols, lowercase,
plus `@123`. It is emailed with the username to the customer email.

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/admin/customers' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE' \
  --form 'company_name=Tata Steel Systems' \
  --form 'contact_person_name=Suresh Kulkarni' \
  --form 'email=suresh.kulkarni@tatasteel.com' \
  --form 'mobile_number=+919820144120' \
  --form 'gst_number=27AABCU9603R1ZM' \
  --form 'billing_address=Plot 4, Industrial Growth Center, Jamshedpur, Jharkhand' \
  --form 'pincode=831001' \
  --form 'status=active'
```

### List customers

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/customers?per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

### Search customers

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/customers/search?q=Tata&per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

### Customer details

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/customers/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

### Update customer

Every update regenerates the password from the current company name, emails the
username/password, and revokes old login tokens.

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/admin/customers/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "company_name": "Tata Steel Systems",
    "contact_person_name": "Suresh Kulkarni",
    "email": "suresh.kulkarni@tatasteel.com",
    "mobile_number": "+919820144120",
    "gst_number": "27AABCU9603R1ZM",
    "billing_address": "Plot 4, Industrial Growth Center, Jamshedpur, Jharkhand",
    "pincode": "831001",
    "status": "active"
  }'
```

### Delete customer

```bash
curl --request DELETE 'http://localhost/asta-engineering/public/api/admin/customers/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

## 6. Site APIs

First call `GET /api/states`, then use its database `id` as `state_id` (not the
LGD code). Site-creation email always goes to the selected customer's email.

### Create site

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/admin/sites' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "customer_id": 1,
    "state_id": 14,
    "site_name": "Jamshedpur Plant B",
    "full_address": "Industrial Area Phase 2, Jamshedpur, Jharkhand",
    "latitude": 22.8046,
    "longitude": 86.2029,
    "email": "plantb@tatasteel.com",
    "mobile_number": "+919820144121",
    "additional_contact_details": "Plant manager available 9 AM to 6 PM",
    "status": "active"
  }'
```

### List sites

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/sites?per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

### Search sites

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/sites/search?q=Jharkhand&per_page=15&page=1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

### Site details

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/admin/sites/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

### Update site

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/admin/sites/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "state_id": 14,
    "site_name": "Jamshedpur Plant B - Updated",
    "full_address": "Industrial Area Phase 2, Jamshedpur, Jharkhand 831001",
    "latitude": 22.8046,
    "longitude": 86.2029,
    "status": "active"
  }'
```

### Delete site

```bash
curl --request DELETE 'http://localhost/asta-engineering/public/api/admin/sites/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

## 7. Admin profile, preferences, and password

### Update profile

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/admin/profile' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "name": "Vikramaditya Deshmukh",
    "email": "vikram.deshmukh@asthaengineering.in",
    "phone": "+91 22 4092 8800"
  }'
```

### Update preferences

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/admin/preferences' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "push_notifications": true,
    "biometric_lock": true,
    "dark_mode": false
  }'
```

### Update password

```bash
curl --request PATCH 'http://localhost/asta-engineering/public/api/admin/password' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "current_password": "Password123",
    "new_password": "NewPassword123",
    "new_password_confirmation": "NewPassword123"
  }'
```

## 8. Logged-in account and logout

```bash
curl --request GET 'http://localhost/asta-engineering/public/api/me' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

```bash
curl --request POST 'http://localhost/asta-engineering/public/api/auth/logout' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer PASTE_BEARER_TOKEN_HERE'
```

## Required local setup

```bash
php artisan migrate
php artisan storage:link
```

Configure `MAIL_*` values in `.env` with a real SMTP provider to deliver email.
