# Database Folder

Use this folder to keep shared database setup files for the project.

Recommended contents:

- `pg_system.sql` for full database import
- optional migration or backup SQL files for teammates

Typical setup flow:

1. Put `pg_system.sql` in this folder
2. Open `phpMyAdmin`
3. Create the target database
4. Import `database/pg_system.sql`
