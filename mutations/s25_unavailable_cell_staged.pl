# Participation and messaging take a staged value under a visibility that hides the membership.
s/if \(AVAILABILITY_FIELDS\.includes\(field\) && HIDING_VISIBILITIES\.includes\(effectiveVisibility\(row\)\)\) \{/if (false) {/;
