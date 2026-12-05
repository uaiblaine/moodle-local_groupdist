s/if \(!\$lock\) \{(\s*\/\/ Not a failure)/if (false) {$1/;
s/\$lock->release\(\);/if (\$lock) {\n                \$lock->release();\n            }/;
