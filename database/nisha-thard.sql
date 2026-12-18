-- Run in one session after the award_key migration. ROLLBACK on error.
START TRANSACTION;
SELECT id,points FROM users WHERE id=64 FOR UPDATE;
SET @ok = EXISTS(SELECT 1 FROM users WHERE id=64 AND name='Nisha Thard' AND type=1 AND status<>3)
 AND 2=(SELECT COUNT(*) FROM user_points WHERE member_id=64 AND event_id IN (42,46) AND deleted_at IS NULL)
 AND 4=(SELECT COUNT(DISTINCT e.id) FROM events e
 JOIN user_reg_events r ON r.eventid=e.id AND r.userid='64' AND r.status=1
 WHERE e.status=1 AND e.deleted_at IS NULL AND (
 (e.id=39 AND e.title='BERLIN UNDERGROUND EDIT') OR (e.id=41 AND e.title='The Alchemy of Stock Markets')
 OR (e.id=42 AND e.title='AI Bootcamp - Prompt To Process') OR (e.id=46 AND e.title='Mexicola')))
 AND NOT EXISTS(SELECT 1 FROM user_points WHERE award_key IN ('bonus:64:42','attendance:64:46'));
UPDATE user_points src JOIN user_points dst ON dst.member_id=src.member_id AND dst.event_id=42
 SET src.credited_points=10, src.note='10 points credited for event attended', src.award_key='attendance:64:46',
 dst.credited_points=15, dst.note='15 points credited for event attended with back to back attendance bonus [moved from Mexicola to AI Workshop 64]', dst.award_key='bonus:64:42'
 WHERE @ok AND src.member_id=64 AND src.event_id=46
 AND src.deleted_at IS NULL AND dst.deleted_at IS NULL
 AND src.credited_points=15 AND src.note='15 points credited for event attended with back to back attendance bonus'
 AND dst.credited_points=10 AND dst.note='10 points credited for event attended'
 AND src.award_key IS NULL AND dst.award_key IS NULL;
SELECT ROW_COUNT() AS rows_changed;
SELECT event_id,credited_points FROM user_points WHERE member_id=64 AND event_id IN (42,46) AND deleted_at IS NULL ORDER BY event_id;
SELECT points,(SELECT SUM(credited_points) FROM user_points WHERE member_id=64 AND deleted_at IS NULL) AS ledger_total FROM users WHERE id=64;
COMMIT;
