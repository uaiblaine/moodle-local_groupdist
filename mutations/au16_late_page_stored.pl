# An answer is used before it is known to be the last one asked.
s/await fetchPage\(state\.offset, PAGESIZE\);/await fetchPage(state.offset, PAGESIZE); state.total = data.total;/;
