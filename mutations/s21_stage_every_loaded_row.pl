# "Set a value..." stages on every loaded row, selected or not.
s/^    state\.picked\.forEach\(\(id\) => \{$/    [...state.rows.keys()].forEach((id) => {/m;
