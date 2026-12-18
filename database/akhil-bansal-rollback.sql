-- Run the whole file in one session after the award_key migration. Stop and ROLLBACK on error.
START TRANSACTION;
SELECT id,points FROM users WHERE id=16 FOR UPDATE;
SELECT id,points FROM cores WHERE id=6 FOR UPDATE;
SET @ok = EXISTS(SELECT 1 FROM users WHERE id=16 AND name='Akhil Bansal' AND type=1 AND status<>3)
 AND EXISTS(SELECT 1 FROM cores WHERE id=6 AND deleted_at IS NULL);
-- Reverse only this exact correction.
SET @ok = @ok AND 2=(SELECT COUNT(*) FROM user_points WHERE member_id=16 AND event_id IN (42,45)
 AND award_key=CONCAT('bonus:16:',event_id) AND credited_points=5 AND deleted_at IS NULL AND note='5 points credited for back to back attendance bonus [Akhil correction 16]')
 AND EXISTS(SELECT 1 FROM user_points WHERE member_id=16 AND event_id=46 AND award_key='attendance:16:46'
 AND credited_points=10 AND deleted_at IS NULL AND note='10 points credited for event attended')
 AND EXISTS(SELECT 1 FROM core_points WHERE member_id=16 AND core_id=6 AND event_id=45 AND award_key='bonus:16:45'
 AND credited_points=5 AND deleted_at IS NULL AND note='5 points credited for member back to back attendance bonus of Akhil Bansal [moved from Mexicola]')
 AND EXISTS(SELECT 1 FROM core_points WHERE member_id=16 AND core_id=6 AND event_id=42 AND award_key='bonus:16:42'
 AND credited_points=5 AND deleted_at IS NULL AND note='5 points credited for member back to back attendance bonus of Akhil Bansal [Akhil correction 16]');
DELETE FROM user_points WHERE @ok AND member_id=16 AND award_key IN ('bonus:16:42','bonus:16:45');
DELETE FROM core_points WHERE @ok AND core_id=6 AND member_id=16 AND award_key='bonus:16:42';
UPDATE user_points SET credited_points=15,note='15 points credited for event attended with back to back attendance bonus',award_key=NULL WHERE @ok AND award_key='attendance:16:46';
UPDATE core_points SET event_id=46,note='5 points credited for member back to back attendance bonus of Akhil Bansal',award_key=NULL WHERE @ok AND award_key='bonus:16:45';
UPDATE users SET points=points-5 WHERE @ok AND id=16;
UPDATE cores SET points=points-5 WHERE @ok AND id=6;
SELECT @ok AS applied, u.name,u.points,
 (SELECT SUM(credited_points) FROM user_points WHERE member_id=16 AND deleted_at IS NULL) AS member_ledger,
 c.name AS core,c.points AS core_points,
 (SELECT SUM(credited_points) FROM core_points WHERE core_id=6 AND deleted_at IS NULL) AS core_ledger
 FROM users u JOIN cores c ON c.id=6 WHERE u.id=16;
COMMIT;
