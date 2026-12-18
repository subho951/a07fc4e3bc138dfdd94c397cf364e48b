-- Requires the award_key migration. Execute the entire file on one connection.
-- Stop on errors and issue ROLLBACK if the connection stays open.
START TRANSACTION;
SELECT id, name, points FROM users WHERE id=90 FOR UPDATE;
SELECT id, name, points FROM cores WHERE id=6 FOR UPDATE;
SET @member_note='5 points credited for back to back attendance bonus [Retreat Reveal correction 90-43]';
SET @core_note='5 points credited for member back to back attendance bonus of Sagar Bhartia [Retreat Reveal correction 90-43]';
SET @eligible = (
    EXISTS (SELECT 1 FROM users WHERE id=90 AND name='Sagar Bhartia' AND type=1 AND status<>3)
    AND 3=(SELECT COUNT(DISTINCT e.id) FROM events e
        JOIN user_reg_events r ON r.eventid=e.id AND r.userid='90' AND r.status=1
        WHERE e.deleted_at IS NULL AND e.status=1 AND (
            (e.id=42 AND e.title='AI Bootcamp - Prompt To Process') OR
            (e.id=41 AND e.title='The Alchemy of Stock Markets') OR
            (e.id=43 AND e.title='ALFA Mixer X Retreal Reveal')))
);
INSERT INTO user_points (member_id,event_id,credited_points,note,award_key)
SELECT 90,43,5,@member_note,'bonus:90:43' FROM DUAL
WHERE @eligible AND NOT EXISTS (
    SELECT 1 FROM user_points WHERE award_key='bonus:90:43'
    OR (member_id=90 AND event_id=43 AND deleted_at IS NULL AND note LIKE '%back to back attendance bonus%')
);
SET @m=ROW_COUNT();
UPDATE users SET points=points+5 WHERE id=90 AND @m=1;

INSERT INTO core_points (core_id,member_id,event_id,meeting_id,credited_points,note,award_key)
SELECT 6,90,43,0,5,@core_note,'bonus:90:43' FROM DUAL
WHERE @eligible AND EXISTS (SELECT 1 FROM cores WHERE id=6 AND deleted_at IS NULL)
AND 6=(SELECT CASE WHEN COUNT(DISTINCT core_id)=1 THEN MIN(core_id) END FROM core_points
    WHERE member_id=90 AND event_id=43 AND meeting_id=0 AND deleted_at IS NULL AND note LIKE '%points credited for event attended%')
AND NOT EXISTS (
    SELECT 1 FROM core_points WHERE award_key='bonus:90:43'
    OR (member_id=90 AND event_id=43 AND deleted_at IS NULL AND note LIKE '%back to back attendance bonus%')
);
SET @c=ROW_COUNT();
UPDATE cores SET points=COALESCE(points,0)+5 WHERE id=6 AND @c=1;
SELECT @m AS member_rows_changed, @c AS core_rows_changed;
SELECT u.name, u.points, (SELECT SUM(credited_points) FROM user_points WHERE member_id=90 AND deleted_at IS NULL) AS ledger_total
FROM users u WHERE u.id=90;
SELECT c.name, c.points, (SELECT SUM(credited_points) FROM core_points WHERE core_id=6 AND deleted_at IS NULL) AS ledger_total
FROM cores c WHERE c.id=6;
COMMIT;
