# A press on the bar waits for the table to be drawn, and springs back meanwhile.
s/(state\.total = state\.scopes\[state\.scope\] \? filtered\(\)\.length : null;\n)    drawBar\(\);\n/$1/;
