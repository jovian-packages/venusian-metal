# AGENTS.md

1. Bindings are ext-metal's, 1:1. This package holds the driver, never Metal calls of its own.
2. The driver answers topside's GPU contracts and decides nothing for an engine: no shader of its own, no draw list.
3. Tests run on the card and read chosen pixels through ext-posi, the suite's alone. No suite presents or opens a window, and nothing depends on the machine's screens.
4. No toolkit code here, and no other library's extension: a lent `CAMetalLayer` comes from a stager's or toolkit's package.
5. Publish prep is part of done: README examples run, `.okf` validated.
