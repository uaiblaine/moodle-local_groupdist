# Treat profile field and cohort ids of another site as this site's.
s/ruleset::KIND_PROFILE, ruleset::KIND_COHORT => !\$samesite,/ruleset::KIND_PROFILE, ruleset::KIND_COHORT => false,/;
