## 1. Build

- [x] 1.1 `EmbedTokenService::unrevokeToken()` stores `unrevokedAt` and `unrevokedBy` with the restored token; add the two properties to the register schema.
- [x] 1.2 `EmbedTokenService::unrevokeToken()` notifies the token's creator; `Notifier` renders it (en, nl).
- [x] 1.3 Reword scenarios 2.8 and 7.6 to the shared limit and name the existing test.
- [x] 1.4 Tests for 9.10 in `EmbedTokenServiceTest` and `NotifierTest`.
