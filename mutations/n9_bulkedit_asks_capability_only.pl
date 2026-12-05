# The bulk edit page asks the capability alone.
s/\\local_groupdist\\local\\access::require_manage_groups\(\$context\);/require_capability(\x27moodle\/course:managegroups\x27, \$context);/;
