# The dialog's validation never asks the membership settings rule.
s/foreach \(group_rules::membership_settings_errors\(\$group, \$this->membership_values\(\$group, \$context\)\) as \$name => \$id\) \{/foreach ([] as \$name => \$id) {/;
