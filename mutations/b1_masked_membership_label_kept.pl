# Show a masked group or cohort rule under its recorded label, which names it.
s/\$this->rule_label\(\$rule, \$source, \$membership && \$masked\)/\$this->rule_label(\$rule, \$source, false)/;
