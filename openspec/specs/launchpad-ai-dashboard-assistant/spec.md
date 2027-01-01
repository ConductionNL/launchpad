---
status: done
---

# Spec: launchpad-ai-dashboard-assistant

**Status:** built (search-ai-dashboard-assistant, 29 Sep 2026)
**Scope:** launchpad
**Tier:** widget-capabilities
**Depends on:** widgets, widget-add-edit-modal, runtime-shell, initial-state-contract, permissions; cross-app runtime: hermiq (chat engine, `/apps/hermiq/api/chat/*`), reached through `@conduction/nextcloud-vue` `useAiChatStream`

## Purpose

An assistant widget (`ai-assistant`) lets a dashboard viewer ask plain-language questions about the dashboard and read the answer as it streams in. The widget is a thin chat surface: every question goes to hermiq, the fleet's chat engine, through nextcloud-vue's `useAiChatStream`. launchpad carries no model client, no model URL and no prompt in code. Tools the model may call run inside hermiq over its governed MCP transport, under OpenRegister RBAC, for the person asking.

Decided on 29 Sep 2026 (DECISIONS row 16, row `a-assistant`), replacing the earlier openconnector-source design.

## Requirements

### Requirement: REQ-ADA-001: The system SHALL register an `ai-assistant` widget type

The widget MUST be registered in `src/constants/widgetRegistry.js` with `renderer`, `form`, `defaultContent`, `displayName` and `icon`, and listed in `lib/widget-types.json`, like every LaunchPad-rendered widget type.

#### Scenario: Widget registered and discoverable

@e2e tests/e2e/launchpad-ai-dashboard-assistant.spec.ts (the widget picker offers ai-assistant with a form and the widget renders in the placement)

- **GIVEN** the registry completeness test
- **WHEN** it runs
- **THEN** `ai-assistant` is in `lib/widget-types.json` and surfaces in `listWidgetTypes()` with a form and a renderer

### Requirement: REQ-ADA-002: The widget content SHALL name only the hermiq agent

The placement MUST persist `{type: 'ai-assistant', content: {agentUuid}}`. `agentUuid` is optional; empty means hermiq's default agent.

#### Scenario: Default agent

@e2e tests/e2e/launchpad-ai-dashboard-assistant.spec.ts (an empty agentUuid is sent as "" and the default agent answers)

- **GIVEN** a placement with `content: {agentUuid: ''}`
- **WHEN** a question is sent
- **THEN** the request carries `agentUuid: ''` and hermiq answers with its default agent

### Requirement: REQ-ADA-003: There SHALL be no manifest entry for the widget

LaunchPad-rendered widgets are declared in the registry, not in `src/manifest.json` `widgets[]`; the assistant follows them. The manifest's `dependencies` MUST NOT list hermiq: hermiq's presence is checked at runtime (REQ-ADA-004).

#### Scenario: Manifest unchanged

@e2e exclude a build-time CLI check over src/manifest.json with nothing for a browser to drive; `npm run check:manifest` (scripts/check-manifest.js, part of `npm run lint`) pins that it passes, and no test pins that the manifest names neither the widget nor hermiq

- **GIVEN** `npm run check:manifest`
- **WHEN** it runs
- **THEN** it passes and the manifest names neither the widget nor hermiq

### Requirement: REQ-ADA-004: Inference SHALL route exclusively through hermiq; launchpad MUST NOT contain an LLM client

Every question MUST go to hermiq's chat endpoints (`/apps/hermiq/api/chat/stream`, falling back to `/apps/hermiq/api/chat/send`) through `useAiChatStream` with `chatAppId: 'hermiq'` and the context `{appId: 'launchpad', pageKind: 'dashboard', objectUuid: <dashboard uuid>, route}`. launchpad source MUST NOT import an LLM SDK, MUST NOT call a model URL, and MUST NOT carry a system prompt in code.

#### Scenario: Question streams through hermiq

@e2e tests/e2e/launchpad-ai-dashboard-assistant.spec.ts (the request carries the dashboard as context and the answer streams in)

- **GIVEN** hermiq is installed and its health probe answers
- **WHEN** Pieter asks "Which of my cases are overdue?" in the assistant widget
- **THEN** the request goes to hermiq with the dashboard as context, and the answer appears as it streams

#### Scenario: hermiq absent

@e2e tests/e2e/launchpad-ai-dashboard-assistant.spec.ts (no input is offered, the widget says why, and the rest of the dashboard works)

- **GIVEN** `GET /apps/hermiq/api/chat/health` does not answer 2xx
- **WHEN** the widget mounts
- **THEN** the input is not offered and the widget says the assistant needs hermiq; the rest of the dashboard works

#### Scenario: No LLM client in launchpad

@e2e exclude a static scan of the src/ tree, not runtime behaviour; pinned by src/components/Widgets/Renderers/__tests__/noModelClient.spec.js

- **GIVEN** the launchpad `src/` tree
- **WHEN** scanned for `openai`, `@anthropic-ai`, `@ollama`, `llphant` imports or a `localhost:11434` string
- **THEN** there are no matches

### Requirement: REQ-ADA-005: Tool calls SHALL be governed by hermiq

launchpad MUST NOT pass a tool list. Which tools the model may call, and on what data, is decided by hermiq for the asking person over its governed MCP transport, under OpenRegister RBAC. `useAiChatStream` carries a fixed context shape, so a per-widget scope is not sent.

#### Scenario: No tools from launchpad

@e2e tests/e2e/launchpad-ai-dashboard-assistant.spec.ts (the request body has message, context and agentUuid and no tools field)

- **GIVEN** any question sent from the widget
- **WHEN** the request body is read
- **THEN** it carries `message`, `context` and `agentUuid`, and no `tools` field

### Requirement: REQ-ADA-006: The widget SHALL render two reply modes, streamed chat and inline summary

A placement of 6 grid cells or more (`gridWidth × gridHeight`) MUST render the chat: a labelled question input, the conversation and the answer as it streams. A smaller placement MUST render summary mode: one "Summarise this dashboard" button that sends the translated question "Summarise this dashboard for me." and shows the latest answer in the cell.

#### Scenario: Large placement renders full chat

@e2e tests/e2e/launchpad-ai-dashboard-assistant.spec.ts (a 4 by 4 placement shows the input and one turn per question)

- **GIVEN** a placement of 4 by 4 cells
- **WHEN** the widget renders and Hermiq answers its health probe
- **THEN** the question input and the conversation are visible, and each question adds a turn

#### Scenario: Small placement renders summary mode

@e2e tests/e2e/launchpad-ai-dashboard-assistant.spec.ts (a 2 by 2 placement summarises on each click and shows the answer in the cell)

- **GIVEN** a placement of 2 by 2 cells
- **WHEN** the viewer clicks "Summarise this dashboard"
- **THEN** the widget sends "Summarise this dashboard for me." to Hermiq and shows the answer in the cell, and each click asks again

### Requirement: REQ-ADA-007: History SHALL live in the browser session, not on a launchpad backend

Conversation turns MUST live only in the widget's own state for the page session. launchpad MUST NOT add a backend table or endpoint for chat history; Hermiq keeps its own conversations.

#### Scenario: History scoped to session

@e2e tests/e2e/launchpad-ai-dashboard-assistant.spec.ts (after a reload the widget is empty and asks for no history)

- **GIVEN** a chat with 3 turns
- **WHEN** the viewer reloads the page
- **THEN** the widget starts empty and makes no history request

#### Scenario: No backend persistence route added

@e2e exclude a read of appinfo/routes.php, not runtime behaviour; no test pins it (no test in tests/Unit or src/**/__tests__ names these paths), and the e2e history-scoped-to-session test asserts the browser asks for no history

- **GIVEN** `appinfo/routes.php` after this widget ships
- **WHEN** it is read
- **THEN** no route matches `chat/history`, `ai/conversation` or `assistant/messages`

## Non-Functional Requirements

- **Accessibility:** answers update inside an `aria-live="polite"` region; the question input has a label and is reachable by keyboard.
- **Localisation:** every string, including the summary question, is in all 36 locales.
- **Privacy:** which model answers, and where it runs, is hermiq's configuration; launchpad sends only the question and the dashboard context.
