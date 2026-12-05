# The earlier draft: load the run by id, then compare its course.
s/\$run = \$DB->get_record\(\x27local_groupdist_run\x27, \[\x27id\x27 => \$runid, \x27courseid\x27 => \$course->id\]\);\n(\s*)if \(!\$run\) \{/\$run = \$DB->get_record(\x27local_groupdist_run\x27, [\x27id\x27 => \$runid], \x27*\x27, MUST_EXIST);\n$1if ((int) \$run->courseid !== (int) \$course->id) {/;
