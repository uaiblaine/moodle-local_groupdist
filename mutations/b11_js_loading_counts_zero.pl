# A scope still loading counts zero under every filter, so the panel is empty.
s/const loaded = state\.barmodule && state\.scopes\[state\.scope\];/const loaded = state.barmodule;/;
