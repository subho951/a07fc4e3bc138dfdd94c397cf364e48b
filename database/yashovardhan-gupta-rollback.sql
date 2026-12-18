-- Requires award_key. Execute as one transaction. Stop and ROLLBACK on error.
START TRANSACTION;
SELECT id,points FROM users WHERE id=127 FOR UPDATE;
SELECT id,points FROM cores WHERE id=5 FOR UPDATE;
SET @ok = EXISTS(SELECT 1 FROM users WHERE id=127 AND name='Yashovardhan Gupta' AND type=1 AND status<>3)
 AND EXISTS(SELECT 1 FROM cores WHERE id=5 AND deleted_at IS NULL);
-- Keep the original attendance rows and balances. Only move the five-point component.
SET @ok = @ok
 AND 2=(SELECT COUNT(*) FROM user_points WHERE member_id=127 AND event_id IN (43,46) AND deleted_at IS NULL)
 AND 3=(SELECT COUNT(*) FROM core_points WHERE member_id=127 AND event_id IN (43,46) AND deleted_at IS NULL)
 AND 2=(SELECT COUNT(DISTINCT event_id) FROM core_points WHERE member_id=127 AND core_id=5 AND event_id IN (43,46)
 AND credited_points=10 AND note LIKE '%event attended%' AND deleted_at IS NULL);
UPDATE user_points src
 JOIN user_points dst ON dst.member_id=src.member_id AND dst.event_id=46
 JOIN core_points cp ON cp.member_id=src.member_id AND cp.event_id=43 AND cp.core_id=5
 SET src.credited_points=10, src.note='10 points credited for event attended', src.award_key=NULL,
 dst.credited_points=15, dst.note='15 points credited for event attended with back to back attendance bonus', dst.award_key=NULL,
 cp.event_id=46, cp.note='5 points credited for member back to back attendance bonus of Yashovardhan Gupta', cp.award_key=NULL
 WHERE @ok AND src.member_id=127 AND src.event_id=43
 AND src.deleted_at IS NULL AND dst.deleted_at IS NULL AND cp.deleted_at IS NULL
 AND src.credited_points=15 AND src.note='15 points credited for event attended with back to back attendance bonus [moved from Mexicola to Retreat Reveal 127]'
 AND dst.credited_points=10 AND dst.note='10 points credited for event attended'
 AND cp.credited_points=5 AND cp.note='5 points credited for member back to back attendance bonus of Yashovardhan Gupta [moved from Mexicola to Retreat Reveal 127]'
 AND src.award_key='bonus:127:43' AND dst.award_key='attendance:127:46' AND cp.award_key='bonus:127:43';
SET @ok = (ROW_COUNT()=3);
SELECT @ok AS applied;
SELECT event_id, SUM(credited_points) AS member_points FROM user_points
 WHERE member_id=127 AND event_id IN (43,46) AND deleted_at IS NULL GROUP BY event_id;
SELECT event_id, SUM(credited_points) AS core_contribution FROM core_points
 WHERE core_id=5 AND member_id=127 AND event_id IN (43,46) AND deleted_at IS NULL GROUP BY event_id;
SELECT u.points AS member_balance, (SELECT SUM(credited_points) FROM user_points WHERE member_id=127 AND deleted_at IS NULL) AS member_ledger,
 c.points AS core_balance, (SELECT SUM(credited_points) FROM core_points WHERE core_id=5 AND deleted_at IS NULL) AS core_ledger
 FROM users u JOIN cores c ON c.id=5 WHERE u.id=127;
COMMIT;
