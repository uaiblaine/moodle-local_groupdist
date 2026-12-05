# A group with no visibility to read (gone, or a restored stand-in) reads as visible to everyone.
s/\$visibility = \$recorded\[\$groupid\] \?\? GROUPS_VISIBILITY_NONE;/\$visibility = \$recorded[\$groupid] ?? GROUPS_VISIBILITY_ALL;/;
