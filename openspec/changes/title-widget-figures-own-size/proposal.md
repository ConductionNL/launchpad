# Proposal: title-widget-figures-own-size

## Why
Coordinator note (1 Dec 13:45): the greeting band of the role start pages is broken (kvk/LpStart, kvk/LpTeamLead): the
greeting and date are pushed out of view. A probe on kvk-demo (run 46669790192, ruud.hofstede) measured why: the
title widget's figures are a CnHeaderWidget whose own sheet (`width: 100%; height: 100%`, loaded after launchpad's)
beats the title widget's `width/height: auto`. The figures take the whole cell (1232 x 271) and, with figuresWrap,
wrap to a row of the cell's height, so the text row sits above the cell (y -3.9, under the header bar). Its empty
320px text column also pushes the tiles to the right. compdiff finds no h1 on either page.

## What changes
TitleWidget only: the figures rules gain the parent class so they win; the header widget's empty text column is not
drawn inside the title widget. This is a fix of the intended layout (no option): every page with title figures
(kvk registratie, kvk teamleider, frankendesk) was drawing the broken band.
