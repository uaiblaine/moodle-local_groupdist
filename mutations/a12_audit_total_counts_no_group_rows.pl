# The recounted total counts the rows without a group.
s/SUM\(CASE WHEN ru\.groupid <> 0 THEN 1 ELSE 0 END\)/COUNT(1)/;
