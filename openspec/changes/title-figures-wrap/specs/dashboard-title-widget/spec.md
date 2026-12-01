## ADDED Requirements

### Requirement: REQ-TTL-011 The figures can wrap under the text

A title placement with figures and `content.figuresWrap` `true` SHALL lay out its text and figures on a wrapping row, so
the figures sit under the text, at its left, when both do not fit side by side. A placement without it SHALL keep the
figures beside the text.

#### Scenario: Figures under a long sentence

- **GIVEN** a title placement with four figures, `figuresWrap` `true` and a sentence wider than the room beside them
- **WHEN** the page renders
- **THEN** the figures form a row under the sentence, starting at the text's left edge

#### Scenario: Default stays beside

- **GIVEN** a title placement with figures and no `figuresWrap`
- **WHEN** the page renders
- **THEN** the figures stand beside the text, as before
