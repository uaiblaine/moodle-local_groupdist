# A record that does not say whether somebody had the answer keeps it.
s/\(\$rule\[\x27held\x27\] \?\? true\)/(\$rule[\x27held\x27] ?? false)/;
