# Sociogram: social overview and seating plan (mod_sociogram)

An activity module for Moodle. Students answer a few short questions about classmates in their own
group, for example who they like to work with. Teachers and mentors get a social overview per group,
signals about students who may need attention, and a seating plan tool that uses the answers.

Requires Moodle 5.1 or later (tested on 5.1, 5.2 and 5.3 LTS).

## Installation

1. Go to *Site administration > Plugins > Install plugins* and upload the ZIP file.
   Or unzip it into `public/mod/` of your Moodle installation, so that `public/mod/sociogram` exists.
2. Follow the upgrade steps that Moodle shows.

No other plugins or libraries are needed. PDF export uses TCPDF, which is part of Moodle.

## Using the activity

1. Add a **Sociogram** activity to a course. Group mode is set to *Separate groups* by default; every group
   is analysed on its own.
2. Choose a ready-made question set or write your own questions. Each question has a type (working together,
   free time, learning, other; positive or negative).
3. Students open the activity and choose classmates from their own group for each question. They never see
   each other's answers.
4. On the activity page the teacher sees per group who has finished and who has not. The list refreshes
   every 30 seconds while the questionnaire is open.

### Opening and closing

- Open or close the questionnaire for a group with **Open now** or **Close now**.
- On the **Open and close** page you see all groups with their status and progress, and you can schedule
  an opening and closing date and time per group, or for several groups at once.
- A group without its own times follows the times in the activity settings.

### Social overview

- **Summary**: each student's position in the group (popular, rejected, neglected, controversial, average,
  following Coie and Dodge), mutual choices and points of attention.
- **Signals**: students who may need attention, such as students who receive no positive choices, with a
  short explanation.
- **Network** and **Circle**: the sociogram as a drawing. A legend on the left stays in view. Show only
  positive, only negative, or all choices. Click a student to see only their arrows.
- **Bar chart**, **Matrix** and **Per student**: who chose whom, per question.
- **Learning pairs**: who can help whom, based on the learning questions.
- **Compare measurements**: two measurements side by side (for example September and February), to see who
  is doing better or worse.

### Seating plan

- Choose a table arrangement (pairs, groups of 3 to 6, horseshoe, single tables) or draw the room yourself.
  Put the board at the top, bottom, left or right.
- Set goals with sliders (working well together, friendships, keeping conflicts apart, including isolated
  students, learning from each other, new contacts) and add your own rules (*not next to*, *next to*,
  *front*, *back*).
- Click **Calculate best seating**, then drag students or click two names to swap them. Lock a student
  to keep them in place.
- Save, print or export as PDF, including the room, goals and rules. The seating plan also works without
  questionnaire answers, using only your own rules.

### Measurements, PDF and question sets

- Start a new measurement on the **Open and close** page. Earlier answers are kept and can be compared.
- **Save as PDF** creates a PDF of the sociogram with an overview per student, of one student (also without
  classmates' names, for a parent meeting), or of the seating plan.
- Ready-made question sets: standard, working together, well-being, and safety and bullying. Teachers can
  save their own questions as a set for colleagues.
- Activity completion: *Student must fill in the sociogram* (the current measurement).

## Site settings

Under *Site administration > Plugins > Activity modules > Sociogram*:

- **Allow negative questions** (on or off). When off, teachers cannot use negative questions and existing
  negative questions are not shown or counted.
- **Remove data about students at the end of the school year**, with the end date. Rooms, table layouts,
  questions and groups are kept.

## Privacy

Students never see each other's answers. Results are only visible to roles with the capability
`mod/sociogram:viewresults` (teachers by default). The plugin implements the Moodle Privacy API for export
and deletion of personal data. Backup and restore include student data only when user data is included.

## Translations

The plugin contains English strings. Other languages, such as Dutch, are available through the Moodle
translation site (AMOS).

## License

2026 Roy Huiskes

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General
Public License as published by the Free Software Foundation, either version 3 of the License, or (at your
option) any later version. This program is distributed in the hope that it will be useful, but WITHOUT ANY
WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details: https://www.gnu.org/licenses/.
