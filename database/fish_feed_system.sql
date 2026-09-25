-- ============================================================
-- FISH GROWTH OPTIMIZATION AND FEED RATION CALCULATION SYSTEM
-- Database Schema
-- ============================================================

-- Create the database
CREATE DATABASE IF NOT EXISTS fish_feed_system
    DEFAULT CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE fish_feed_system;

-- ============================================================
-- TABLE: users
-- User authentication and role-based access control
-- ============================================================
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) DEFAULT NULL,
    role ENUM('admin', 'attendant') NOT NULL DEFAULT 'attendant',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: species
-- Fish species with growth and feeding parameters
-- ============================================================
CREATE TABLE IF NOT EXISTS species (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scientific_name VARCHAR(100) NOT NULL,
    common_name VARCHAR(100) NOT NULL,
    juvenile_feeding_rate DECIMAL(5,2) NOT NULL COMMENT 'Feeding rate percent for juvenile stage',
    grower_feeding_rate DECIMAL(5,2) NOT NULL COMMENT 'Feeding rate percent for grower stage',
    adult_feeding_rate DECIMAL(5,2) NOT NULL COMMENT 'Feeding rate percent for adult stage',
    protein_requirement DECIMAL(5,2) NOT NULL COMMENT 'Crude protein requirement percent',
    optimal_temp_min DECIMAL(4,1) NOT NULL DEFAULT 24.0 COMMENT 'Minimum optimal water temp in Celsius',
    optimal_temp_max DECIMAL(4,1) NOT NULL DEFAULT 30.0 COMMENT 'Maximum optimal water temp in Celsius',
    growth_coefficient DECIMAL(6,4) NOT NULL DEFAULT 0.8000 COMMENT 'Von Bertalanffy k value',
    max_weight_kg DECIMAL(6,3) NOT NULL DEFAULT 2.000 COMMENT 'Asymptotic maximum weight in kg',
    juvenile_max_g DECIMAL(7,2) NOT NULL DEFAULT 50.00 COMMENT 'Weight threshold for juvenile stage in grams',
    grower_max_g DECIMAL(7,2) NOT NULL DEFAULT 300.00 COMMENT 'Weight threshold for grower stage in grams',
    description TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_scientific_name (scientific_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: ponds
-- Pond management and configuration
-- ============================================================
CREATE TABLE IF NOT EXISTS ponds (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pond_name VARCHAR(50) NOT NULL UNIQUE,
    pond_type ENUM('earthen', 'concrete', 'tarpaulin', 'plastic') NOT NULL DEFAULT 'earthen',
    fish_capacity INT UNSIGNED NOT NULL DEFAULT 500 COMMENT 'Maximum number of fish',
    length_m DECIMAL(6,2) DEFAULT NULL,
    width_m DECIMAL(6,2) DEFAULT NULL,
    depth_m DECIMAL(4,2) DEFAULT NULL,
    water_source VARCHAR(50) DEFAULT NULL,
    status ENUM('active', 'inactive', 'under_maintenance') NOT NULL DEFAULT 'active',
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: batches
-- Fish batches stocked in ponds (production cycles)
-- ============================================================
CREATE TABLE IF NOT EXISTS batches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_code VARCHAR(20) NOT NULL UNIQUE,
    pond_id INT UNSIGNED NOT NULL,
    species_id INT UNSIGNED NOT NULL,
    stocking_date DATE NOT NULL,
    initial_count INT UNSIGNED NOT NULL,
    initial_avg_weight_g DECIMAL(7,2) NOT NULL DEFAULT 10.00,
    current_count INT UNSIGNED NOT NULL,
    current_avg_weight_g DECIMAL(7,2) NOT NULL DEFAULT 10.00,
    status ENUM('active', 'harvested', 'terminated') NOT NULL DEFAULT 'active',
    harvest_date DATE DEFAULT NULL,
    harvest_weight_kg DECIMAL(8,2) DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pond_id (pond_id),
    INDEX idx_species_id (species_id),
    INDEX idx_status (status),
    FOREIGN KEY (pond_id) REFERENCES ponds(id) ON DELETE CASCADE,
    FOREIGN KEY (species_id) REFERENCES species(id) ON DELETE RESTRICT,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: feeding_logs
-- Daily feeding records per batch
-- ============================================================
CREATE TABLE IF NOT EXISTS feeding_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id INT UNSIGNED NOT NULL,
    feed_date DATE NOT NULL,
    feed_type VARCHAR(50) NOT NULL COMMENT 'e.g. Pellet, Mash, Crumble',
    feed_brand VARCHAR(100) DEFAULT NULL COMMENT 'e.g. Coppens, Vital Feed',
    quantity_kg DECIMAL(7,3) NOT NULL,
    feeding_session ENUM('morning', 'evening', 'full_day') NOT NULL DEFAULT 'full_day',
    mortality_count INT UNSIGNED NOT NULL DEFAULT 0,
    water_temp DECIMAL(4,1) DEFAULT NULL,
    ph_level DECIMAL(4,2) DEFAULT NULL,
    dissolved_oxygen DECIMAL(4,2) DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    recorded_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_batch_id (batch_id),
    INDEX idx_feed_date (feed_date),
    FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: growth_records
-- Periodic sampling and biomass estimation
-- ============================================================
CREATE TABLE IF NOT EXISTS growth_records (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id INT UNSIGNED NOT NULL,
    sample_date DATE NOT NULL,
    sample_count INT UNSIGNED NOT NULL COMMENT 'Number of fish sampled',
    sample_total_weight_g DECIMAL(9,2) NOT NULL COMMENT 'Total weight of sampled fish in grams',
    avg_weight_g DECIMAL(7,2) NOT NULL COMMENT 'Computed average weight per fish',
    estimated_population INT UNSIGNED NOT NULL COMMENT 'Current estimated fish count',
    estimated_biomass_kg DECIMAL(8,3) NOT NULL COMMENT 'Computed total biomass in kg',
    recorded_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_batch_id (batch_id),
    INDEX idx_sample_date (sample_date),
    FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: feed_inventory
-- Feed stock tracking
-- ============================================================
CREATE TABLE IF NOT EXISTS feed_inventory (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    feed_brand VARCHAR(100) NOT NULL,
    feed_type VARCHAR(50) NOT NULL COMMENT 'e.g. 2mm Pellet, 4mm Pellet',
    protein_content DECIMAL(5,2) DEFAULT NULL,
    quantity_kg DECIMAL(8,2) NOT NULL,
    unit_cost DECIMAL(10,2) DEFAULT NULL,
    date_received DATE NOT NULL,
    supplier VARCHAR(100) DEFAULT NULL,
    status ENUM('available', 'low', 'exhausted') NOT NULL DEFAULT 'available',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: feed_rations
-- Calculated daily feed rations (output of the algorithm)
-- ============================================================
CREATE TABLE IF NOT EXISTS feed_rations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id INT UNSIGNED NOT NULL,
    ration_date DATE NOT NULL,
    estimated_biomass_kg DECIMAL(8,3) NOT NULL,
    growth_stage ENUM('juvenile', 'grower', 'adult') NOT NULL,
    feeding_rate_percent DECIMAL(5,2) NOT NULL,
    daily_ration_kg DECIMAL(7,3) NOT NULL,
    morning_ration_kg DECIMAL(7,3) NOT NULL,
    evening_ration_kg DECIMAL(7,3) NOT NULL,
    water_temp DECIMAL(4,1) DEFAULT NULL,
    ph_level DECIMAL(4,2) DEFAULT NULL,
    dissolved_oxygen DECIMAL(4,2) DEFAULT NULL,
    calculated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_batch_id (batch_id),
    INDEX idx_ration_date (ration_date),
    FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED DATA: Default admin user
-- Username: admin | Password: admin123
-- ============================================================
INSERT INTO users (username, password, full_name, email, role) VALUES
('admin', '$2y$10$8K1p/a0dL1LXMIgoEDFrwOe6eHZMVj7S5rJtgvQXlhQl1JqF.F8O2', 'System Administrator', 'admin@fishsystem.com', 'admin');

-- ============================================================
-- SEED DATA: Fish species with scientifically accurate parameters
-- Sources: NRC (2011), Hepher (1978)
-- ============================================================
INSERT INTO species (scientific_name, common_name, juvenile_feeding_rate, grower_feeding_rate, adult_feeding_rate, protein_requirement, optimal_temp_min, optimal_temp_max, growth_coefficient, max_weight_kg, juvenile_max_g, grower_max_g, description) VALUES
('Clarias gariepinus', 'African Catfish', 8.00, 5.00, 3.00, 35.00, 24.0, 32.0, 0.9500, 3.500, 50.00, 400.00, 'Hardy freshwater catfish native to Africa. Fast growing, tolerant of low oxygen. Dominant species in Nigerian aquaculture.'),
('Oreochromis niloticus', 'Nile Tilapia', 6.00, 4.00, 2.50, 30.00, 22.0, 30.0, 0.7200, 2.500, 40.00, 250.00, 'Widely farmed freshwater fish. Efficient feed converter, good flesh quality. Second most popular species in Nigeria.'),
('Heterobranchus longifilis', 'Vundu Catfish', 7.50, 4.50, 2.80, 32.00, 23.0, 31.0, 0.6800, 5.000, 60.00, 500.00, 'Large African catfish species. Slower growing than Clarias but reaches larger size. Valued in local markets.'),
('Clarias x Heterobranchus', 'Catfish Hybrid (Heteroclarias)', 7.80, 4.80, 2.90, 33.00, 23.0, 31.0, 0.8500, 4.000, 55.00, 450.00, 'Hybrid cross between Clarias and Heterobranchus. Combines fast growth of Clarias with large size of Heterobranchus.');

-- ============================================================
-- SEED DATA: Sample ponds
-- ============================================================
INSERT INTO ponds (pond_name, pond_type, fish_capacity, length_m, width_m, depth_m, water_source, status) VALUES
('Pond A', 'earthen', 1000, 20.00, 10.00, 1.20, 'Borehole', 'active'),
('Pond B', 'earthen', 800, 16.00, 10.00, 1.20, 'Borehole', 'active'),
('Pond C', 'concrete', 500, 10.00, 5.00, 1.00, 'Borehole', 'active'),
('Pond D', 'tarpaulin', 300, 6.00, 4.00, 0.90, 'Well', 'active'),
('Pond E', 'earthen', 1200, 24.00, 12.00, 1.50, 'Stream', 'inactive');

-- ============================================================
-- SEED DATA: Sample feed inventory
-- ============================================================
INSERT INTO feed_inventory (feed_brand, feed_type, protein_content, quantity_kg, unit_cost, date_received, supplier, status) VALUES
('Coppens', '2mm Pellet', 36.00, 150.00, 18500.00, '2026-07-01', 'Aqua Feeds Nigeria Ltd', 'available'),
('Coppens', '4mm Pellet', 32.00, 200.00, 17000.00, '2026-07-01', 'Aqua Feeds Nigeria Ltd', 'available'),
('Vital Feed', '3mm Pellet', 34.00, 100.00, 16500.00, '2026-07-15', 'Grand Cereals Ltd', 'available'),
('Top Feed', '2mm Pellet', 35.00, 75.00, 17500.00, '2026-07-20', 'Ultimate Crops', 'low');