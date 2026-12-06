# The client's sort compares names without numeric collation.
s/\{numeric: true, sensitivity: 'base'\}/{sensitivity: 'base'}/g;
