# The snapshot no longer records each destination's visibility.
s/\n\s*\x27visibility\x27 => \(int\) \(\$visibility\[\$group\[\x27id\x27\]\] \?\? GROUPS_VISIBILITY_NONE\),//;
