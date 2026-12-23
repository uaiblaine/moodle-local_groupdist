# The count without a value leaves the kept participants out, unlike the figures.
s/\$missing = \(\$novalue\[\$i\] \?\? 0\) \+ count/\$missing = (\$novalue[\$i] ?? 0) + 0 * count/;
