# The lock button's name is built from format_string(), which escapes it before the template does.
s/(\$groupid = \(int\) \$group->id;\n\s*\$name = )plaintext::format\(\$group->name, \$context\)/$1format_string(\$group->name, true, ['context' => \$context])/;
