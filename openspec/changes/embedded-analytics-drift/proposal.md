# Proposal: embedded analytics code and spec agree on un-revoking and the rate limit

## Why

Scenario 9.10 says un-revoking a token records who restored it and when, and tells its creator. The code only cleared the revocation fields and wrote an audit line. Scenarios 2.8 and 7.6 said one token form MAY have a stricter limit, which contradicted 2.7 and the code, where both forms share one limit and a test pins it.

## What changes

- `EmbedToken::unrevoked()` sets `unrevokedAt` and `unrevokedBy`; the register schema gets the two properties (tokens are OpenRegister objects, so no database migration is needed). A later revocation clears them again.
- `EmbedTokenService::unrevokeToken()` sends the token's creator a notification, shown in English and Dutch.
- Scenarios 2.8 and 7.6 now say both forms share the configured limit and name the existing test.
