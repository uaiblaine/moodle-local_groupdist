# The offset moves before the cards are drawn, so a retry skips them.
s/const shown = state\.offset \+ data\.groups\.length;/const shown = state.offset + data.groups.length; state.offset = shown;/;
