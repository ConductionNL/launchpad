# Design

The title widget is `height: 100%` with `box-sizing: border-box` and centres its content, so padding one end by twice
the offset moves the centre by exactly the offset without changing the cell or the band. The value is content, not a
`styleConfig.cssVars` entry: CnWidgetWrapper only applies the library's `--cn-*` variables, and the title widget's own
variables are `--lp-title-*`. The range is capped at 32px so a typo cannot push the greeting out of its cell.

The -12 for kvk is computed, not measured: today's greeting is 6.2px low with 88px tiles; one-line tiles are 76px, which
centres the block 6px lower. The next compdiff run confirms it.
