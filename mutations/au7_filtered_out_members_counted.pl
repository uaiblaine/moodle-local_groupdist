# A member the role filter leaves out counts in the balance.
s/array_keys\(array_intersect_key\(\$group\[\x27existing\x27\], \$distribution->users\)\)/array_keys(\$group[\x27existing\x27])/;
