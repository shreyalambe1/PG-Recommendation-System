# PG System

PG System is a PHP + MySQL paying guest management project built for localhost/XAMPP use. It includes owner and guest flows, booking management, agreements, notifications, and Google Maps based location support.

## Requirements

- XAMPP
- PHP 8+
- MySQL
- Internet connection
- Google Maps API key

## Installation

1. Install XAMPP on your system.
2. Start `Apache` and `MySQL` from the XAMPP Control Panel.
3. Copy this project folder into:
   `htdocs/pg_system`
4. Import the database:
   `pg_system.sql`
5. Open the project in your browser:
   `http://localhost/pg_system`

If your team keeps the SQL export in a shared location, place it inside the `database/` folder for consistency before importing.

## Google Maps Setup

1. Open:
   `https://console.cloud.google.com/`
2. Create or open your Google Cloud project.
3. Enable:
   - `Maps JavaScript API`
   - `Places API`
4. Generate an API key.
5. Add the key in your local `.env` file:

```env
GOOGLE_MAPS_API_KEY=PASTE_YOUR_REAL_KEY_HERE
```

6. The shared loader reads the key through:
   `config/google_maps.php`

For localhost safety, restrict the key to your dev referrers such as:

- `http://localhost/*`
- `http://127.0.0.1/*`
- `http://localhost:8080/*`

## Features

- Owner module
- Guest module
- Bed booking system
- Smart PG recommendation
- Agreement system
- Notifications
- Distance-based PG search
- Google Places autocomplete for owner and guest location search

## Team Setup

Teammates only need:

- XAMPP
- Database import
- Google API key

After setup, they can run the same localhost URL:
`http://localhost/pg_system`

## Project Structure

- `owner/`
- `guest/`
- `uploads/`
- `config/`
- `database/`

## Troubleshooting

### Apache Not Starting

- Check whether port `80` or `443` is already in use.
- Close conflicting apps like Skype, IIS, Docker, or other local servers.
- Change Apache ports from XAMPP settings if needed.

### MySQL Port Issue

- Check whether port `3306` is already being used.
- Stop other MySQL services running on the laptop.
- Change the MySQL port in XAMPP and update your DB connection if your team uses a custom port.

### Database Import Issue

- Make sure MySQL is running before importing.
- Open `phpMyAdmin` and create the database first if required.
- Re-import `pg_system.sql`.
- If `pg_system.sql` is not available in your copy, ask your teammate for the latest export and place it in `database/`.

### Google API Issue

- Confirm that `Maps JavaScript API` and `Places API` are enabled.
- Check that `GOOGLE_MAPS_API_KEY` is present in your local `.env` file.
- Make sure billing and API restrictions are configured correctly in Google Cloud.
- Verify localhost referrer restrictions if autocomplete does not load.
<<<<<<< HEAD

=======
>>>>>>> 7cc1009 (Initial project import)
