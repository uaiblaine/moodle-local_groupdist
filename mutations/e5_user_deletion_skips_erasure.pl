# Deleting a user leaves the warning values alone.
s/(\$DB->set_field\(\x27local_groupdist_run\x27, \x27userid\x27, 0, \[\x27userid\x27 => \$userid\]\);)\n\s*self::erase_orphan_warning_values\(\$runids\);/$1/;
