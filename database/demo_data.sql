-- Farm records for fish_feed_system.
-- Sign-in: admin / admin123 and employee / employee123.
-- Safe to re-run: existing records are updated or skipped.

USE fish_feed_system;
START TRANSACTION;

UPDATE ponds
SET pond_name = CASE pond_name
    WHEN 'Demo - Grow-out East' THEN 'East Grow-out'
    WHEN 'Demo - Tilapia Pond' THEN 'Tilapia Unit'
    WHEN 'Demo - Hybrid Pond' THEN 'Hybrid Unit'
    WHEN 'Demo - Harvested Cycle' THEN 'Harvest Pond'
    ELSE pond_name
END,
notes = CASE
    WHEN notes = 'Portfolio demonstration data.' THEN 'Borehole-fed production pond.'
    ELSE notes
END
WHERE pond_name IN (
    'Demo - Grow-out East',
    'Demo - Tilapia Pond',
    'Demo - Hybrid Pond',
    'Demo - Harvested Cycle'
);

UPDATE batches
SET batch_code = CASE batch_code
    WHEN 'DEMO-CAT-001' THEN 'CAT-2026-001'
    WHEN 'DEMO-TIL-001' THEN 'TIL-2026-001'
    WHEN 'DEMO-HYB-001' THEN 'HYB-2026-001'
    WHEN 'DEMO-HAR-001' THEN 'CAT-2026-002'
    ELSE batch_code
END,
notes = CASE
    WHEN notes = 'Portfolio demonstration data.' THEN 'Regular production cycle.'
    ELSE notes
END
WHERE batch_code IN ('DEMO-CAT-001', 'DEMO-TIL-001', 'DEMO-HYB-001', 'DEMO-HAR-001');

UPDATE feeding_logs
SET notes = 'Routine feeding and water-quality check.'
WHERE notes = 'Portfolio demo feeding and water-quality record.';

UPDATE users
SET full_name = 'Farm Attendant',
    email = 'staff@fishsystem.com'
WHERE username = 'employee'
  AND full_name = 'Demo Farm Employee';

INSERT INTO users (username, password, full_name, email, role, is_active)
SELECT 'employee', '$2y$10$wGaYz2jW5CDhixdd.wV32Ogk8NeitT9WtfMkhXqem1pQNFOUkiOO2', 'Farm Attendant', 'staff@fishsystem.com', 'attendant', 1
WHERE NOT EXISTS (SELECT 1 FROM users WHERE username = 'employee');

INSERT INTO ponds (pond_name, pond_type, fish_capacity, length_m, width_m, depth_m, water_source, status, notes)
SELECT seed_data.pond_name, seed_data.pond_type, seed_data.fish_capacity, seed_data.length_m, seed_data.width_m, seed_data.depth_m, 'Borehole', 'active', 'Borehole-fed production pond.'
FROM (
    SELECT 'East Grow-out' AS pond_name, 'earthen' AS pond_type, 1200 AS fish_capacity, 20.00 AS length_m, 12.00 AS width_m, 1.40 AS depth_m
    UNION ALL SELECT 'Tilapia Unit', 'concrete', 1000, 15.00, 8.00, 1.20
    UNION ALL SELECT 'Hybrid Unit', 'tarpaulin', 800, 10.00, 8.00, 1.00
    UNION ALL SELECT 'Harvest Pond', 'plastic', 1000, 12.00, 8.00, 1.00
) AS seed_data
WHERE NOT EXISTS (SELECT 1 FROM ponds WHERE pond_name = seed_data.pond_name);

SET @admin_id = (SELECT id FROM users WHERE username = 'admin' LIMIT 1);
SET @employee_id = (SELECT id FROM users WHERE username = 'employee' LIMIT 1);

INSERT INTO batches (
    batch_code, pond_id, species_id, stocking_date, initial_count,
    initial_avg_weight_g, current_count, current_avg_weight_g, status,
    harvest_date, harvest_weight_kg, notes, created_by
)
SELECT
    seed_data.batch_code, p.id, s.id, DATE_SUB(CURDATE(), INTERVAL 120 DAY),
    seed_data.initial_count, seed_data.initial_avg_weight_g, seed_data.current_count,
    seed_data.current_avg_weight_g, seed_data.status,
    IF(seed_data.status = 'harvested', DATE_SUB(CURDATE(), INTERVAL 1 DAY), NULL),
    seed_data.harvest_weight_kg, 'Regular production cycle.', @admin_id
FROM (
    SELECT 'CAT-2026-001' AS batch_code, 'East Grow-out' AS pond_name, 'Clarias gariepinus' AS scientific_name, 1000 AS initial_count, 20.00 AS initial_avg_weight_g, 950 AS current_count, 145.00 AS current_avg_weight_g, 'active' AS status, NULL AS harvest_weight_kg
    UNION ALL SELECT 'TIL-2026-001', 'Tilapia Unit', 'Oreochromis niloticus', 800, 18.00, 755, 110.00, 'active', NULL
    UNION ALL SELECT 'HYB-2026-001', 'Hybrid Unit', 'Clarias x Heterobranchus', 600, 25.00, 570, 180.00, 'active', NULL
    UNION ALL SELECT 'CAT-2026-002', 'Harvest Pond', 'Clarias gariepinus', 900, 15.00, 830, 300.00, 'harvested', 249.00
) AS seed_data
INNER JOIN ponds p ON p.pond_name = seed_data.pond_name
INNER JOIN species s ON s.scientific_name = seed_data.scientific_name
WHERE NOT EXISTS (SELECT 1 FROM batches WHERE batch_code = seed_data.batch_code);

INSERT INTO growth_records (
    batch_id, sample_date, sample_count, sample_total_weight_g, avg_weight_g,
    estimated_population, estimated_biomass_kg, recorded_by
)
SELECT
    b.id,
    DATE_SUB(CURDATE(), INTERVAL sample.day_offset DAY),
    30,
    ROUND((b.initial_avg_weight_g + (b.current_avg_weight_g - b.initial_avg_weight_g) * (120 - sample.day_offset) / 120) * 30, 2),
    ROUND(b.initial_avg_weight_g + (b.current_avg_weight_g - b.initial_avg_weight_g) * (120 - sample.day_offset) / 120, 2),
    b.initial_count - FLOOR((b.initial_count - b.current_count) * (120 - sample.day_offset) / 120),
    ROUND((b.initial_count - FLOOR((b.initial_count - b.current_count) * (120 - sample.day_offset) / 120))
        * (b.initial_avg_weight_g + (b.current_avg_weight_g - b.initial_avg_weight_g) * (120 - sample.day_offset) / 120) / 1000, 3),
    IF(sample.day_offset % 2 = 0, @employee_id, @admin_id)
FROM batches b
CROSS JOIN (
    SELECT 90 AS day_offset
    UNION ALL SELECT 60
    UNION ALL SELECT 30
    UNION ALL SELECT 7
) AS sample
WHERE b.batch_code IN ('CAT-2026-001', 'TIL-2026-001', 'HYB-2026-001', 'CAT-2026-002')
  AND NOT EXISTS (
      SELECT 1 FROM growth_records gr
      WHERE gr.batch_id = b.id
        AND gr.sample_date = DATE_SUB(CURDATE(), INTERVAL sample.day_offset DAY)
  );

INSERT INTO feeding_logs (
    batch_id, feed_date, feed_type, feed_brand, quantity_kg, feeding_session,
    mortality_count, water_temp, ph_level, dissolved_oxygen, notes, recorded_by
)
SELECT
    b.id,
    DATE_SUB(CURDATE(), INTERVAL days.day_offset DAY),
    'pellet',
    'Coppens',
    ROUND((
        (b.initial_count * b.initial_avg_weight_g / 1000)
        + ((IF(b.status = 'harvested', b.harvest_weight_kg, b.current_count * b.current_avg_weight_g / 1000)
            - b.initial_count * b.initial_avg_weight_g / 1000) * (120 - days.day_offset) / 120)
    ) * 0.025, 3),
    'full_day',
    FLOOR((b.initial_count - b.current_count) * (120 - days.day_offset) / 120)
        - FLOOR((b.initial_count - b.current_count) * (119 - days.day_offset) / 120),
    ROUND(27 + (days.day_offset % 4) * 0.4, 1),
    ROUND(7.0 + (days.day_offset % 3) * 0.1, 2),
    ROUND(5.2 + (days.day_offset % 4) * 0.2, 2),
    'Routine feeding and water-quality check.',
    IF(days.day_offset % 2 = 0, @employee_id, @admin_id)
FROM batches b
CROSS JOIN (
    SELECT tens.n * 10 + units.n AS day_offset
    FROM (
        SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3
        UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7
        UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11
    ) AS tens
    CROSS JOIN (
        SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3
        UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7
        UNION ALL SELECT 8 UNION ALL SELECT 9
    ) AS units
) AS days
WHERE b.batch_code IN ('CAT-2026-001', 'TIL-2026-001', 'HYB-2026-001', 'CAT-2026-002')
  AND days.day_offset < 120
  AND (b.status != 'harvested' OR days.day_offset >= DATEDIFF(CURDATE(), b.harvest_date))
  AND NOT EXISTS (
      SELECT 1 FROM feeding_logs fl
      WHERE fl.batch_id = b.id
        AND fl.feed_date = DATE_SUB(CURDATE(), INTERVAL days.day_offset DAY)
  );

INSERT INTO feed_rations (
    batch_id, ration_date, estimated_biomass_kg, growth_stage,
    feeding_rate_percent, daily_ration_kg, morning_ration_kg,
    evening_ration_kg, water_temp, ph_level, dissolved_oxygen
)
SELECT
    b.id,
    DATE_SUB(CURDATE(), INTERVAL days.day_offset DAY),
    ROUND((b.current_count * b.current_avg_weight_g / 1000), 3),
    CASE
        WHEN b.current_avg_weight_g <= s.juvenile_max_g THEN 'juvenile'
        WHEN b.current_avg_weight_g <= s.grower_max_g THEN 'grower'
        ELSE 'adult'
    END,
    CASE
        WHEN b.current_avg_weight_g <= s.juvenile_max_g THEN s.juvenile_feeding_rate
        WHEN b.current_avg_weight_g <= s.grower_max_g THEN s.grower_feeding_rate
        ELSE s.adult_feeding_rate
    END,
    ROUND((b.current_count * b.current_avg_weight_g / 1000) *
        CASE
            WHEN b.current_avg_weight_g <= s.juvenile_max_g THEN s.juvenile_feeding_rate
            WHEN b.current_avg_weight_g <= s.grower_max_g THEN s.grower_feeding_rate
            ELSE s.adult_feeding_rate
        END / 100, 3),
    ROUND((b.current_count * b.current_avg_weight_g / 1000) *
        CASE
            WHEN b.current_avg_weight_g <= s.juvenile_max_g THEN s.juvenile_feeding_rate
            WHEN b.current_avg_weight_g <= s.grower_max_g THEN s.grower_feeding_rate
            ELSE s.adult_feeding_rate
        END / 200, 3),
    ROUND((b.current_count * b.current_avg_weight_g / 1000) *
        CASE
            WHEN b.current_avg_weight_g <= s.juvenile_max_g THEN s.juvenile_feeding_rate
            WHEN b.current_avg_weight_g <= s.grower_max_g THEN s.grower_feeding_rate
            ELSE s.adult_feeding_rate
        END / 200, 3),
    28.0, 7.10, 5.60
FROM batches b
INNER JOIN species s ON s.id = b.species_id
CROSS JOIN (
    SELECT 0 AS day_offset
    UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3
    UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6
) AS days
WHERE b.batch_code IN ('CAT-2026-001', 'TIL-2026-001', 'HYB-2026-001', 'CAT-2026-002')
  AND (b.status != 'harvested' OR days.day_offset >= DATEDIFF(CURDATE(), b.harvest_date))
  AND NOT EXISTS (
      SELECT 1 FROM feed_rations fr
      WHERE fr.batch_id = b.id
        AND fr.ration_date = DATE_SUB(CURDATE(), INTERVAL days.day_offset DAY)
  );

COMMIT;
