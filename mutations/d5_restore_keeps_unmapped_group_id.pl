# The earlier draft: keep the backup's id for a group that did not travel.
s/(protected function map_group\(int \$oldid\): int \{\n)/$1        if (\$oldid > 0 \&\& (int) \$this->get_mappingid(\x27group\x27, \$oldid, 0) <= 0) {\n            return \$oldid;\n        }\n/;
