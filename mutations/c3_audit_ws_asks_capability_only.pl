# The web services ask the capability alone, as before the rule function.
s/\\local_groupdist\\local\\auditaccess::require_read\(\$context\);/require_capability(\x27local\/groupdist:viewauditlog\x27, \$context);/;
