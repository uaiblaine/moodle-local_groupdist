# The lock never reads the members: a change to a locked setting is saved.
s/\$locked \?\?= group_rules::is_locked\(\(int\) \$group->id\);/\$locked = false;/;
