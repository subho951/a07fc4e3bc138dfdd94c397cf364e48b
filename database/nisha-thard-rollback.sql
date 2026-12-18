-- Run in one session after the award_key migration. ROLLBACK on error.
START TRANSACTION;
SELECT id,points FROM users WHERE id=64 FOR UPDATE;
SET @ok = EXISTS(SELECT 1 FROM users WHERE id=64 AND name='Nisha Thard' AND type=1 AND status<>3)
 AND 2=(SELECT COUNT(*) FROM user_points WHERE member_id=64 AND event_id IN (42,46) AND deleted_at IS NULL);
UPDATE user_points src JOIN user_points dst ON dst.member_id=src.member_id AND dst.event_id=46
 SET src.credited_points=10, src.note='10 points credited for event attended', src.award_key=NULL,
 dst.credited_points=15, dst.note='15 points credited for event attended with back to back attendance bonus', dst.award_key=NULL
 WHERE @ok AND src.member_id=64 AND src.event_id=42
 AND src.deleted_at IS NULL AND dst.deleted_at IS NULL
 AND src.credited_points=15 AND src.note='15 points credited for event attended with back to back attendance bonus [moved from Mexicola to AI Workshop 64]'
 AND dst.credited_points=10 AND dst.note='10 points credited for event attended'
 AND src.award_key='bonus:64:42' AND dst.award_key='attendance:64:46';
SELECT ROW_COUNT() AS rows_changed;
SELECT event_id,credited_points FROM user_points WHERE member_id=64 AND event_id IN (42,46) AND deleted_at IS NULL ORDER BY event_id;
SELECT points,(SELECT SUM(credited_points) FROM user_points WHERE member_id=64 AND deleted_at IS NULL) AS ledger_total FROM users WHERE id=64;
COMMIT;
