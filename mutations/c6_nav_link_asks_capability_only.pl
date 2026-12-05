# The Reports link is offered on the capability alone.
s/if \(!\\local_groupdist\\local\\auditaccess::can_read\(\$context\)\) \{/if (!has_capability(\x27local\/groupdist:viewauditlog\x27, \$context)) {/;
