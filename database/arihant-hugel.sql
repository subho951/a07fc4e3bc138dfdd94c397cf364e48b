-- Run in one session. On error stop and ROLLBACK.
START TRANSACTION;
SELECT id, name, points FROM users WHERE id=24 FOR UPDATE;
SELECT id, credited_points, note FROM user_points
 WHERE member_id=24 AND event_id=51 AND deleted_at IS NULL FOR UPDATE;
SET @eligible = (SELECT COUNT(*) FROM user_points
 WHERE member_id=24 AND event_id=51 AND deleted_at IS NULL
 AND note LIKE '%points credited for event attended%') = 1;
UPDATE users u JOIN user_points p ON p.member_id=u.id
 JOIN events e ON e.id=p.event_id
 SET u.points=u.points-10, p.credited_points=0,
 p.note='10 points credited for event attended, reversed in full [HUGEL 24-51]'
 WHERE @eligible AND u.id=24 AND u.name='Arihant Jain' AND u.type=1
 AND e.id=51 AND e.title='HUGEL Music Concert - 25th December'
 AND p.deleted_at IS NULL AND p.credited_points=10
 AND p.note='10 points credited for event attended' AND u.points>=10;
SELECT ROW_COUNT() AS rows_changed;
SELECT u.name,u.points,(SELECT SUM(credited_points) FROM user_points WHERE member_id=u.id AND deleted_at IS NULL) AS ledger_total,
 p.credited_points AS hugel_credit,p.note FROM users u JOIN user_points p ON p.member_id=u.id
 WHERE u.id=24 AND p.event_id=51 AND p.deleted_at IS NULL;
COMMIT;
