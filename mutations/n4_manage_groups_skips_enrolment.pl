# Editing groups drops the active way in.
s/has_capability\(\x27moodle\/course:managegroups\x27, \$context\) && self::enters\(\$context\)/has_capability(\x27moodle\/course:managegroups\x27, \$context)/;
