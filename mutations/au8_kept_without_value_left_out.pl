# The count without a value leaves the kept participants out, unlike the table.
s/\$missing = \(\$novalue\[\$i\] \?\? 0\) \+ count/\$missing = (\$novalue[\$i] ?? 0) + 0 * count/;
