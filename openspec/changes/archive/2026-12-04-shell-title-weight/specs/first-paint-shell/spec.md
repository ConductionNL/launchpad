# Delta: first-paint-shell

## ADDED Requirements

### Requirement: REQ-FPS-007a The shell draws the title in the widget's weight

The first-paint shell SHALL draw a board's title heading in the same font weight as the mounted title widget, so the
mounted heading paints the same box as the shell's heading and the page's first useful content stays the shell's
paint (REQ-FPS-007).

#### Scenario: A board whose largest text is its title

- **GIVEN** Hanneke's start board "Management information", whose title is the largest text on the first screen
- **WHEN** the page loads and the title widget mounts over the shell
- **THEN** the heading MUST keep its weight, and the page's largest contentful paint MUST remain the shell's heading

@e2e exclude pinned by Vitest TitleWidget.firstContent.style.spec (the shell's and the widget's title weights are equal)
