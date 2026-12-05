# The status page offers the log on the capability alone.
s/\$run && \\local_groupdist\\local\\auditaccess::can_read\(\$context\)/\$run \&\& has_capability(\x27local\/groupdist:viewauditlog\x27, \$context)/;
