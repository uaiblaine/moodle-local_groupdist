# The stored widths are read whole, a forged or stale key included.
s/(\$stored = self::decode\(get_user_preferences\(self::PREFERENCE, null, \$userid\)\);\n\s*)\$widths = \[\];/$1\$widths = \$stored;/;
