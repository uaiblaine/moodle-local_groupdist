# The settings modal asks the capability alone.
s/access::require_manage_groups\(\$context\);/require_capability(\x27moodle\/course:managegroups\x27, \$context);/;
