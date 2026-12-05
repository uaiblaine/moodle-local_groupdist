s/if \(!\$lock\) \{(\s*redirect\(\$statusurl)/if (false) {$1/;
s/\$lock->release\(\);/if (\$lock) {\n        \$lock->release();\n    }/;
