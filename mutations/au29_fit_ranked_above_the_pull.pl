# A group that takes the whole cluster outranks the one a kept member is in.
s/\$bond = \[-\(\$prefer\[\$index\] \?\? 0\), \(int\) \$overflow, -\$room\];/\$bond = [(int) \$overflow, -\$room, -(\$prefer[\$index] ?? 0)];/;
