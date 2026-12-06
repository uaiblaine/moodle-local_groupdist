# The selected scope reads the posted ids as given, not intersected with the destination groups.
s/\$destinations = array_intersect_key\(\$destinations, \$wanted\);/global \$DB; \$destinations = \$DB->get_records_list('groups', 'id', array_keys(\$wanted));/;
