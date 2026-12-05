# A group with no visibility to read (gone, or a restored stand-in) reads as visible to everyone.
s/\$visibility = \$effective\[\$groupid\] \?\? GROUPS_VISIBILITY_NONE;/\$visibility = \$effective[\$groupid] ?? GROUPS_VISIBILITY_ALL;/;
