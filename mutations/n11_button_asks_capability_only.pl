# The distribute button asks the capability alone.
s/\\local_groupdist\\local\\access::may_distribute\(\$context\)/has_capability(\x27local\/groupdist:distribute\x27, \$context)/;
