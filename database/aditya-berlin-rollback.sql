-- Requires the award_key migration. Execute the entire file on one connection.
-- Stop on errors and issue ROLLBACK if the connection stays open.
START TRANSACTION;
SELECT id, name, points FROM users WHERE id=15 FOR UPDATE;
SELECT id, name, points FROM cores WHERE id=3 FOR UPDATE;
SET @member_note='5 points credited for back to back attendance bonus [Berlin correction 15-39]';
SET @core_note='5 points credited for member back to back attendance bonus of Aditya Vikram Mehta [Berlin correction 15-39]';
-- Only reverse entries marked by this correction.
DELETE FROM user_points WHERE member_id=15 AND event_id=39 AND award_key='bonus:15:39'
AND credited_points=5 AND BINARY note=BINARY @member_note AND deleted_at IS NULL;
SET @m=ROW_COUNT();
UPDATE users SET points=points-5 WHERE id=15 AND @m=1;
DELETE FROM core_points WHERE core_id=3 AND member_id=15 AND event_id=39 AND award_key='bonus:15:39'
AND credited_points=5 AND BINARY note=BINARY @core_note AND deleted_at IS NULL;
SET @c=ROW_COUNT();
UPDATE cores SET points=points-5 WHERE id=3 AND @c=1;
SELECT @m AS member_rows_changed, @c AS core_rows_changed;
SELECT u.name, u.points, (SELECT SUM(credited_points) FROM user_points WHERE member_id=15 AND deleted_at IS NULL) AS ledger_total
FROM users u WHERE u.id=15;
SELECT c.name, c.points, (SELECT SUM(credited_points) FROM core_points WHERE core_id=3 AND deleted_at IS NULL) AS ledger_total
FROM cores c WHERE c.id=3;
COMMIT;
