# A run recorded without visibility never reads the live group.
s/if \(\$unrecorded\) \{/if (false) {/;
