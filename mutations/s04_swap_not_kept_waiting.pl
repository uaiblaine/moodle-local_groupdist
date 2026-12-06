# A group refused for waiting on another leaves the pending set, so its partner reads a plain conflict.
s/if \(!in_array\(\$name, \$waiting, true\)\) \{/if (true) {/;
