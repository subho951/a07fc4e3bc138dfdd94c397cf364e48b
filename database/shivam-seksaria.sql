-- Run the whole file in one session after the award_key migration. Stop and ROLLBACK on error.
START TRANSACTION;
SELECT id,points FROM users WHERE id=97 FOR UPDATE;
SELECT id,points FROM cores WHERE id=6 FOR UPDATE;
SET @ok = EXISTS(SELECT 1 FROM users WHERE id=97 AND name='Shivam Seksaria' AND type=1 AND status<>3)
 AND EXISTS(SELECT 1 FROM cores WHERE id=6 AND deleted_at IS NULL);
-- Verify all six attended events and the historical core.
SET @ok = @ok AND 6=(SELECT COUNT(DISTINCT e.id) FROM events e
 JOIN user_reg_events r ON r.eventid=e.id AND r.userid='97' AND r.status=1
 JOIN core_points cp ON cp.event_id=e.id AND cp.member_id=97 AND cp.core_id=6 AND cp.deleted_at IS NULL
 AND cp.credited_points=10 AND cp.note LIKE '%event attended%'
 WHERE e.status=1 AND e.deleted_at IS NULL AND e.id IN (39,41,42,43,46,45))
 AND 2=(SELECT COUNT(DISTINCT event_id) FROM user_points WHERE member_id=97 AND event_id IN (42,45)
 AND credited_points=10 AND deleted_at IS NULL AND note='10 points credited for event attended')
 AND 1=(SELECT COUNT(*) FROM user_points WHERE member_id=97 AND event_id=46 AND credited_points=15
 AND award_key IS NULL AND deleted_at IS NULL AND note='15 points credited for event attended with back to back attendance bonus')
 AND 1=(SELECT COUNT(*) FROM core_points WHERE member_id=97 AND core_id=6 AND event_id=46 AND credited_points=5
 AND award_key IS NULL AND deleted_at IS NULL AND note='5 points credited for member back to back attendance bonus of Shivam Seksaria')
 AND 1=(SELECT COUNT(*) FROM user_points WHERE member_id=97 AND event_id IN (42,45,46)
 AND deleted_at IS NULL AND note LIKE '%back to back attendance bonus%')
 AND 1=(SELECT COUNT(*) FROM core_points WHERE member_id=97 AND event_id IN (42,45,46)
 AND deleted_at IS NULL AND note LIKE '%back to back attendance bonus%')
 AND NOT EXISTS(SELECT 1 FROM user_points WHERE award_key IN ('bonus:97:42','bonus:97:45','attendance:97:46'))
 AND NOT EXISTS(SELECT 1 FROM core_points WHERE award_key IN ('bonus:97:42','bonus:97:45'));

-- Preserve the Mexicola attendance. Move the existing core bonus to IIM.
UPDATE user_points SET credited_points=10,note='10 points credited for event attended',award_key='attendance:97:46'
 WHERE @ok AND member_id=97 AND event_id=46 AND credited_points=15 AND deleted_at IS NULL AND note='15 points credited for event attended with back to back attendance bonus';
UPDATE core_points SET event_id=45,award_key='bonus:97:45',note='5 points credited for member back to back attendance bonus of Shivam Seksaria [moved from Mexicola]'
 WHERE @ok AND member_id=97 AND core_id=6 AND event_id=46 AND deleted_at IS NULL AND credited_points=5 AND note='5 points credited for member back to back attendance bonus of Shivam Seksaria';
INSERT INTO user_points(member_id,event_id,credited_points,note,award_key)
 SELECT 97,id,5,'5 points credited for back to back attendance bonus [Shivam correction 97]',CONCAT('bonus:97:',id) FROM events WHERE @ok AND id IN (42,45);
INSERT INTO core_points(core_id,member_id,event_id,meeting_id,credited_points,note,award_key)
 SELECT 6,97,42,0,5,'5 points credited for member back to back attendance bonus of Shivam Seksaria [Shivam correction 97]','bonus:97:42' FROM DUAL WHERE @ok;
UPDATE users SET points=points+5 WHERE @ok AND id=97;
UPDATE cores SET points=points+5 WHERE @ok AND id=6;
SELECT @ok AS applied, u.name,u.points,
 (SELECT SUM(credited_points) FROM user_points WHERE member_id=97 AND deleted_at IS NULL) AS member_ledger,
 c.name AS core,c.points AS core_points,
 (SELECT SUM(credited_points) FROM core_points WHERE core_id=6 AND deleted_at IS NULL) AS core_ledger
 FROM users u JOIN cores c ON c.id=6 WHERE u.id=97;
COMMIT;
