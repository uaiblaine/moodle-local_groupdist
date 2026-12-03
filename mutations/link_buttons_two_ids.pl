# Drop the second id of the link buttons' rule: (1,2,0) loses to core's dark-mode underline of #region-main.
s/^#page-wrapper #page \.local-groupdist-auditsection \.btn-link\[data-action="loadmembers"\],/#page .local-groupdist-auditsection .btn-link[data-action="loadmembers"],/m;
