# Read a rule a restore could not resolve like any other.
s/\$masked = !empty\(\$rule\[\x27unresolved\x27\]\)\n\s+\|\| self::/\$masked = self::/;
