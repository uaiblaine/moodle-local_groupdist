# Groups that take the cluster are ranked by their order alone.
s/array_merge\(\$key, \[\$groupstate\[\x27final\x27\], \$index\]\)/array_merge(\$key, [\$index])/;
