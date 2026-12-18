-- Requires award_key. Execute as one transaction. Stop and ROLLBACK on error.
START TRANSACTION;
SELECT id,points FROM users WHERE id=53 FOR UPDATE;
SELECT id,points FROM cores WHERE id=3 FOR UPDATE;
SET @ok = EXISTS(SELECT 1 FROM users WHERE id=53 AND name='Maninder Singh' AND type=1 AND status<>3)
 AND EXISTS(SELECT 1 FROM cores WHERE id=3 AND deleted_at IS NULL);
SET @ok = @ok AND 4=(SELECT COUNT(DISTINCT e.id) FROM events e
 JOIN user_reg_events r ON r.eventid=e.id AND r.userid='53' AND r.status=1
 WHERE e.status=1 AND e.deleted_at IS NULL AND (
 (e.id=37 AND e.title='Lets Vote!') OR (e.id=36 AND e.title='Decoding Indian Politics with Raghav Chadha')
 OR (e.id=39 AND e.title='BERLIN UNDERGROUND EDIT') OR (e.id=46 AND e.title='Mexicola')))
 AND NOT EXISTS (SELECT 1 FROM user_points WHERE award_key IN ('bonus:53:39','attendance:53:46'))
 AND NOT EXISTS (SELECT 1 FROM core_points WHERE award_key='bonus:53:39');
-- Keep the original attendance rows and balances. Only move the five-point component.
SET @ok = @ok
 AND 2=(SELECT COUNT(*) FROM user_points WHERE member_id=53 AND event_id IN (39,46) AND deleted_at IS NULL)
 AND 3=(SELECT COUNT(*) FROM core_points WHERE member_id=53 AND event_id IN (39,46) AND deleted_at IS NULL)
 AND 2=(SELECT COUNT(DISTINCT event_id) FROM core_points WHERE member_id=53 AND core_id=3 AND event_id IN (39,46)
 AND credited_points=10 AND note LIKE '%event attended%' AND deleted_at IS NULL);
UPDATE user_points src
 JOIN user_points dst ON dst.member_id=src.member_id AND dst.event_id=39
 JOIN core_points cp ON cp.member_id=src.member_id AND cp.event_id=46 AND cp.core_id=3
 SET src.credited_points=10, src.note='10 points credited for event attended', src.award_key='attendance:53:46',
 dst.credited_points=15, dst.note='15 points credited for event attended with back to back attendance bonus [moved from Mexicola to Berlin 53]', dst.award_key='bonus:53:39',
 cp.event_id=39, cp.note='5 points credited for member back to back attendance bonus of Maninder Singh [moved from Mexicola to Berlin 53]', cp.award_key='bonus:53:39'
 WHERE @ok AND src.member_id=53 AND src.event_id=46
 AND src.deleted_at IS NULL AND dst.deleted_at IS NULL AND cp.deleted_at IS NULL
 AND src.credited_points=15 AND src.note='15 points credited for event attended with back to back attendance bonus'
 AND dst.credited_points=10 AND dst.note='10 points credited for event attended'
 AND cp.credited_points=5 AND cp.note='5 points credited for member back to back attendance bonus of Maninder Singh'
 AND src.award_key IS NULL AND dst.award_key IS NULL AND cp.award_key IS NULL;
SET @ok = (ROW_COUNT()=3);
SELECT @ok AS applied;
SELECT event_id, SUM(credited_points) AS member_points FROM user_points
 WHERE member_id=53 AND event_id IN (39,46) AND deleted_at IS NULL GROUP BY event_id;
SELECT event_id, SUM(credited_points) AS core_contribution FROM core_points
 WHERE core_id=3 AND member_id=53 AND event_id IN (39,46) AND deleted_at IS NULL GROUP BY event_id;
SELECT u.points AS member_balance, (SELECT SUM(credited_points) FROM user_points WHERE member_id=53 AND deleted_at IS NULL) AS member_ledger,
 c.points AS core_balance, (SELECT SUM(credited_points) FROM core_points WHERE core_id=3 AND deleted_at IS NULL) AS core_ledger
 FROM users u JOIN cores c ON c.id=3 WHERE u.id=53;
COMMIT;
