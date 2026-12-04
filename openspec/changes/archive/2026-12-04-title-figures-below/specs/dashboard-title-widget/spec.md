## ADDED Requirements

### Requirement: REQ-TTL-014 The figures can always stand under the text

A title placement with figures and `content.figuresBelow` `true` SHALL lay out its figures on a row of their own under
the text, starting at the text's left edge, whether or not both would fit side by side, and SHALL keep the page's
controls at the top right. A placement without it SHALL lay out as before.

#### Scenario: Figures under a short sentence

- **GIVEN** a title placement with five figures, `figuresBelow` `true` and a sentence that fits beside them
- **WHEN** the page renders at 1440 wide
- **THEN** the figures form a row under the sentence, starting at the text's left edge

#### Scenario: Default unchanged

- **GIVEN** a title placement with figures and no `figuresBelow`
- **WHEN** the page renders
- **THEN** the figures stand beside the text, or wrap under it only with `figuresWrap`, as before
