# Owner Model Queries Used in PG System

## 1. Owner Login Query (owner_login.php)
```sql
SELECT * FROM owners WHERE email='$email' AND password='$password'
```
- Purpose: Authenticate owner login by checking email and password.

## 2. Get Owner ID Query (owner_dashboard.php)
```sql
SELECT id FROM owners WHERE email='$email'
```
- Purpose: Retrieve owner ID for session management in dashboard.

## 3. Get Owner ID Query (add_pg.php)
```sql
SELECT id FROM owners WHERE email='$email'
```
- Purpose: Get owner ID when adding a new PG listing.

## 4. Get Owner ID Query (pg_management.php)
```sql
SELECT id FROM owners WHERE email=?
```
- Purpose: Prepared statement to get owner ID for PG management.

## 5. Check Email Exists Query (owner_register.php)
```sql
SELECT * FROM owners WHERE email='$email'
```
- Purpose: Check if email already exists during registration.

## 6. Insert New Owner Query (owner_register.php)
```sql
INSERT INTO owners(name, phone, address, email, password)
VALUES('$name', '$phone', '$address', '$email', '$hashed_password')
```
- Purpose: Register a new owner account.

## Database Schema (owners table)
- id (primary key, auto-increment)
- name
- phone
- address
- email (unique)
- password (hashed)

## Notes
- All queries use the 'owners' table.
- Email is used as the unique identifier for owners.
- Passwords should be hashed (using password_hash in PHP).
- Prepared statements are used where possible for security.