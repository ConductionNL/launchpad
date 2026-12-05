# Design
A wrapper class from placement content (as `content.frame: 'announcement'`), CSS in launchpad's workspace.css next to
the flat tree rules, one class more specific than them so it wins only where set. The chevron is a masked SVG in the
row's `::after`, in `--color-text-maxcontrast`, so every set colours it. No nextcloud-vue change: the tree markup is
unchanged.
