# The settings modal's lock buttons are added whether or not the group is locked.
s/\n\s*\$this->add_lock_buttons\(\$group, \$context\);\n(\s*\}\n)/\n$1        \$this->add_lock_buttons(\$group, \$context);\n/;
