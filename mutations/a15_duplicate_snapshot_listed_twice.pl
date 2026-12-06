# A group named twice in the snapshot is listed twice.
s/ && !isset\(\$this->snapshotgroups\[\$groupid\]\)\)/)/;
s/\$this->snapshotgroups\[\$groupid\] = \$group;/\$this->snapshotgroups[] = \$group;/;
