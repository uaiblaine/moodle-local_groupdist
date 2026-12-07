# A stored width below its column's own minimum is kept (the grammar's floor is 80 for every column).
s/min\(max\(\$stored\[\$key\], \$size\['min'\]\), self::MAX\)/min(\$stored[\$key], self::MAX)/;
