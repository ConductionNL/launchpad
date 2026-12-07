---
title: A dashboard in more than one language
sidebar_label: Languages
---

<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->

# A dashboard in more than one language

A dashboard has one layout. A language adds texts to it, never widgets: the same widgets sit in the same places for
every reader, and each reader sees the texts in the language of their Nextcloud.

## Which language a reader sees

A reader sees each text in the language of their Nextcloud. When a text is not filled in that language, they see it
in the primary language of the dashboard. A link to a public dashboard, a kiosk screen or an embed can name the
language with `?lang=en`; a public link otherwise follows the browser's language.

## Add a language

Open the dashboard settings and choose **Languages**. Under **Add language** pick the language and choose **Add**.
A new language starts empty: readers in that language see the primary language until you fill in the texts.

Each language has its own name and description of the dashboard. The tab shows per language how many widget texts it
has, for example "9 of 14 widget texts, 5 fall back to Dutch".

## Translate the widget texts

Widget texts are translated in the window of each widget. Open a widget's settings: above **Content** you find
**Language of the texts**, with one button per language. Choose a language and fill in the texts. Under each field you
see the text in the primary language, or that the field is still empty. The source, the colour and every other setting
are the same for every language.

## Make another language primary

Choose **Make primary language** on the language. Every text keeps its language: a text that was only filled in the
old primary language stays in that language.

## Remove a language

Choose **Remove language**. After the confirmation the name, the description and every widget text in that language
are removed. Readers in that language then see the primary language.

## Versions

A version holds every language at once. Restoring a version brings back every language with its texts.
