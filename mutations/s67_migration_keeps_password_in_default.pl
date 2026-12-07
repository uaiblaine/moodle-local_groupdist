# The legacy migration's default set keeps password fields.
s/array_diff\(array_map\(\[self::class, 'field_key'\], array_values\(\$fields\)\), \$secret\)/array_map([self::class, 'field_key'], array_values(\$fields))/;
