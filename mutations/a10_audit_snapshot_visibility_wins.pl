# The live visibility replaces nothing the snapshot recorded: the snapshot wins.
s/max\(\$effective\[\(int\) \$groupid\] \?\? GROUPS_VISIBILITY_ALL, \(int\) \$visibility\)/\$effective[(int) \$groupid] ?? (int) \$visibility/;
