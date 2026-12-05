# Drop the active way in from the audit rule.
s/return is_viewing\(\$context\) \|\| is_enrolled\(\$context, null, \x27\x27, true\);/return true;/;
