# Design

Two figures read the closed cases differently:
- the bar per case type: the mean working hours from start to end (the working clock counts the working days in
  [start, end) at 8 hours), over cases closed in the past month;
- the 3,4 figure: the mean calendar days of every case closed in the past 12 months.

Working days per case: eenmanszaak 1,1,1,1,2; wijziging 2,2; uitschrijving 2,2,3; functionaris 3x6 and 4; bv 4x4 and
3; UBO 4x6 and 5; buitenlandse 6, 7. Spans with 5 or more working days cross one weekend (+2 calendar days). That makes
106 calendar days over 31 cases, plus 0378 (4), 0379 (3) and 0207 (3): 116 / 34 = 3,4.

A start pinned as `{{date:-A@S}}` falls in [t-A, t-A+6]. The end, written as `{{date:-(A-d)@weekday(S+d)}}`, is then
exactly d days later, because that weekday occurs once in the 7-day window. A - d stays within 7..27, so every end falls
before today and within the past month.

Checked by a simulation of the token resolution and both formulas on 18 install days (every weekday of two weeks,
1 and 31 March, 15 January). Every day gives the board's seven values and 3,4. The same simulation on the previous set
reproduces the live values of report 20261202-1215 exactly. Holidays inside the window (late December) can move a value
by a tenth.
