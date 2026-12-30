-- MySQL 8. Pemeriksaan baca-saja, tanpa isi baris log.
SELECT DATABASE() AS target_schema, VERSION() AS db_version, @@session.sql_mode AS sql_mode,
       @@session.time_zone AS session_zone, @@global.time_zone AS server_zone,
       @@collation_connection AS connection_collation, @@session.lock_wait_timeout AS ddl_wait_seconds;
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, TABLE_ROWS AS estimated_rows, DATA_LENGTH, INDEX_LENGTH
FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
AND (TABLE_NAME IN ('activities','audit_logs','elabel_activity_logs') OR LEFT(TABLE_NAME,9)='activity_')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLLATION_NAME
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
AND (TABLE_NAME IN ('activities','audit_logs','elabel_activity_logs') OR LEFT(TABLE_NAME,9)='activity_')
ORDER BY TABLE_NAME, ORDINAL_POSITION;
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, INDEX_TYPE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS indexed_columns
FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
AND (TABLE_NAME IN ('activities','audit_logs','elabel_activity_logs') OR LEFT(TABLE_NAME,9)='activity_')
GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE, INDEX_TYPE ORDER BY TABLE_NAME, INDEX_NAME;
SELECT TABLE_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME, UPDATE_RULE, DELETE_RULE
FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()
AND (TABLE_NAME IN ('activities','audit_logs','elabel_activity_logs') OR LEFT(TABLE_NAME,9)='activity_'
OR REFERENCED_TABLE_NAME IN ('activities','audit_logs','elabel_activity_logs') OR LEFT(REFERENCED_TABLE_NAME,9)='activity_');
SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING, EVENT_MANIPULATION
FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()
AND (EVENT_OBJECT_TABLE IN ('activities','audit_logs','elabel_activity_logs') OR LEFT(EVENT_OBJECT_TABLE,9)='activity_'
OR LEFT(TRIGGER_NAME,8) IN ('trg_aaj_','trg_arr_','trg_arc_'));
SELECT migration, batch FROM migrations WHERE migration IN (
'2026_12_30_000001_create_activity_event_projections_table',
'2026_12_30_000002_create_activity_admin_journals_table',
'2026_12_30_000003_create_activity_retention_foundation_tables',
'2026_12_30_000004_add_activity_source_timeline_indexes',
'2026_12_30_000005_create_activity_idempotency_keys_table');
