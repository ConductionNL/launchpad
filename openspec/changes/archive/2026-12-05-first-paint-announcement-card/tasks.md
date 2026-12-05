# Tasks

- [x] 1.1 FirstPaintAnnouncement picks the first announcement an announcement-frame placement shows, from the carried reads (REQ-FPS-012)
- [x] 1.2 FirstPaintShell carries it on the frame; FirstPaintPage hands the page's reads to the shell
- [x] 1.3 templates/index.php draws it in the flat card's sizes (chip, 17px title, 15px body clamped to three lines)
- [x] 1.4 Tests: FirstPaintAnnouncementTest, FirstPaintShellTest
- [x] 2.1 Measure LpToday (pieter) before/after on the reference stack (in the PR): #3519, nginx + php-fpm + MariaDB + Redis, NC 34.0.6, 3 interleaved rounds of 7 warm loads; first useful content 636-784 ms before, 280-328 ms after (floor 264-340), totals unchanged within noise
