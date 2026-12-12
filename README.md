# Fish Growth System

Fish Growth System helps farm teams keep operational records for ponds, species, production batches, feeding, and growth. Employees can record day-to-day activity and review batch performance, while administrators manage users and access.

## Platform features

- Pond and fish-species records
- Production batch tracking by pond and species
- Feeding and mortality logs
- Feed-ration estimates using batch biomass, growth stage, species settings, and optional water temperature
- Growth and feed-consumption reports, including feed conversion ratio
- Administrator tools for user and role management

Feed-ration outputs are estimates based on recorded farm data and configured species parameters; they should be reviewed by farm staff before use.

## Technology

- PHP and MySQL
- Bootstrap 5
- JavaScript and Chart.js
- Apache (XAMPP supported)

## Local setup

1. Install XAMPP and start Apache and MySQL.
2. Place the project in `C:\xampp\htdocs\fish-growth-system`.
3. Import `database/fish_feed_system.sql` into MySQL to create the application schema. To populate a local demonstration, import `database/demo_data.sql` afterward.
4. Review the connection settings in `config/database.php` for your local environment.
5. Open `http://localhost/fish-growth-system/`.

The included demo records are for local testing and demonstration. Replace sample data and local database credentials before any public deployment.
