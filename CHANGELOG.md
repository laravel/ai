# Release Notes

## [Unreleased](https://github.com/laravel/ai/compare/v1.7.0...1.x)

## [v1.7.0](https://github.com/laravel/ai/compare/v1.6.0...v1.7.0) - 2026-12-18

### What's Changed

* Add a conversation cache point on Bedrock by [@Hamaad616](https://github.com/Hamaad616) in https://github.com/laravel/ai/pull/1276
* Add agent guidance by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1296
* \[1.x\] Match plain provider file IDs in store fake assertions by [@sonuyadav51](https://github.com/sonuyadav51) in https://github.com/laravel/ai/pull/1295
* \[1.x\] Give each sub-agent delegation its own conversation by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1300
* Store unescaped Unicode in conversation JSON columns by [@Marre-86](https://github.com/Marre-86) in https://github.com/laravel/ai/pull/1297
* \[1.x\] Expose the raw provider usage payload on streamed steps by [@sandiprv9898](https://github.com/sandiprv9898) in https://github.com/laravel/ai/pull/1301
* \[1.x\] Allow queueing transcriptions of remote audio by [@SanthoshSiddegowda](https://github.com/SanthoshSiddegowda) in https://github.com/laravel/ai/pull/1283
* \[1.x\] Ignore trailing reasoning items when mapping the Responses finish reason by [@trungdev05](https://github.com/trungdev05) in https://github.com/laravel/ai/pull/1298
* Bump vite from 8.3.5 to 8.4.4 in /workbench by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/ai/pull/1307
* Revert "\[1.x\] Expose the raw provider usage payload on streamed steps" by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1308
* \[1.x\] Add embeddings and decisions to the Laravel Cloud provider by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1309

### New Contributors

* [@sonuyadav51](https://github.com/sonuyadav51) made their first contribution in https://github.com/laravel/ai/pull/1295
* [@Marre-86](https://github.com/Marre-86) made their first contribution in https://github.com/laravel/ai/pull/1297
* [@sandiprv9898](https://github.com/sandiprv9898) made their first contribution in https://github.com/laravel/ai/pull/1301
* [@SanthoshSiddegowda](https://github.com/SanthoshSiddegowda) made their first contribution in https://github.com/laravel/ai/pull/1283
* [@trungdev05](https://github.com/trungdev05) made their first contribution in https://github.com/laravel/ai/pull/1298

**Full Changelog**: https://github.com/laravel/ai/compare/v1.6.0...v1.7.0

## [v1.6.0](https://github.com/laravel/ai/compare/v1.4.3...v1.6.0) - 2026-12-08

* Fix Laravel Cloud gateway by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1285
* \[1.x\] Send a tool step's thinking back to Ollama by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1281
* \[1.x\] Let ElevenLabs fetch remote audio for transcription by [@mathcrln](https://github.com/mathcrln) in https://github.com/laravel/ai/pull/1284
* \[1.x\] Reject a fake reranking response that is not a ranking by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1286
* \[1.x\] Number repeated Bedrock document names by [@Hamaad616](https://github.com/Hamaad616) in https://github.com/laravel/ai/pull/1270
* \[1.x\] Throw when a stream ends before its finish event by [@Tarek-yagami](https://github.com/Tarek-yagami) in https://github.com/laravel/ai/pull/1279
* \[1.x\] Trim the generated conversation title by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1287
* Support audio attachments on the OpenAI-compatible driver by [@bibrokhim](https://github.com/bibrokhim) in https://github.com/laravel/ai/pull/1291
* Skip PCM wrapping for Gemini audio that is already WAV by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/ai/pull/1290

## [v1.4.3](https://github.com/laravel/ai/compare/v1.4.2...v1.4.3) - 2026-11-27

### What's Changed

* Update provider text models to the latest releases by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1261
* Throw failover exceptions for OpenRouter errors in a 200 response by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/ai/pull/1263
* \[1.x\] Show the conversation ownership check in the Boost skill by [@npelto](https://github.com/npelto) in https://github.com/laravel/ai/pull/1266
* \[1.x\] Support image masks for OpenAI image edits by [@dwivedianuj9118](https://github.com/dwivedianuj9118) in https://github.com/laravel/ai/pull/1260
* \[1.x\] Honor the CacheInstructions attribute on OpenRouter by [@cyppe](https://github.com/cyppe) in https://github.com/laravel/ai/pull/1256
* \[1.x\] Include invocation_id in ProviderToolEvent payload by [@imsvidskiy](https://github.com/imsvidskiy) in https://github.com/laravel/ai/pull/1252
* \[1.x\] Keep the usage a provider reported before a stream failed by [@pawell67](https://github.com/pawell67) in https://github.com/laravel/ai/pull/1248
* \[1.x\] List the documents in a vector store by [@heyzainali](https://github.com/heyzainali) in https://github.com/laravel/ai/pull/1264
* \[1.x\] Fix large PDF attachments rejected by OpenRouter by [@cyppe](https://github.com/cyppe) in https://github.com/laravel/ai/pull/1267
* \[1.x\] Send resumed tool results in the order the calls were made by [@pawell67](https://github.com/pawell67) in https://github.com/laravel/ai/pull/1247
* \[1.x\] Let similarity search subclasses override the search by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1237

### New Contributors

* [@npelto](https://github.com/npelto) made their first contribution in https://github.com/laravel/ai/pull/1266
* [@cyppe](https://github.com/cyppe) made their first contribution in https://github.com/laravel/ai/pull/1256
* [@imsvidskiy](https://github.com/imsvidskiy) made their first contribution in https://github.com/laravel/ai/pull/1252
* [@pawell67](https://github.com/pawell67) made their first contribution in https://github.com/laravel/ai/pull/1248
* [@heyzainali](https://github.com/heyzainali) made their first contribution in https://github.com/laravel/ai/pull/1264

**Full Changelog**: https://github.com/laravel/ai/compare/v1.4.2...v1.4.3

## [v1.4.2](https://github.com/laravel/ai/compare/v1.4.1...v1.4.2) - 2026-11-23

### What's Changed

* Flag failed tool results as errors when sending them to Anthropic by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/1250
* Keep the Anthropic tool definitions cache breakpoint off deferred tools by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/1249
* Honor the agent tool choice with Anthropic native structured output by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/1251
* \[1.x\] Replay reasoning on the OpenAI-compatible provider in tool loops by [@Tarek-yagami](https://github.com/Tarek-yagami) in https://github.com/laravel/ai/pull/1245
* \[1.x\] Keep the provider call id when replaying an AG-UI tool result by [@ChrisReid](https://github.com/ChrisReid) in https://github.com/laravel/ai/pull/1241
* \[1.x\] Stream tool input as it arrives by [@vinitkadam03](https://github.com/vinitkadam03) in https://github.com/laravel/ai/pull/1239
* \[1.x\] Honor the Strict attribute on Mistral and OpenRouter tools by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1233

### New Contributors

* [@Tarek-yagami](https://github.com/Tarek-yagami) made their first contribution in https://github.com/laravel/ai/pull/1245
* [@ChrisReid](https://github.com/ChrisReid) made their first contribution in https://github.com/laravel/ai/pull/1241

**Full Changelog**: https://github.com/laravel/ai/compare/v1.4.1...v1.4.2

## [v1.4.1](https://github.com/laravel/ai/compare/v1.4.0...v1.4.1) - 2026-11-13

### What's Changed

* Hint at a missing or invalid API key when a provider returns a 401 by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1215
* Surface Anthropic web search results as citations by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/1214
* Add support for Gemini Decisions API by [@crojasaragonez](https://github.com/crojasaragonez) in https://github.com/laravel/ai/pull/1231
* Update OpenAI transcription and image models by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1217
* Forward attachment provider options to Anthropic text generation requests by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/1220
* Honor the Strict attribute on Anthropic tools by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/1219
* Decode structured output from a code fence with unpaired backticks by [@andreilungeanu](https://github.com/andreilungeanu) in https://github.com/laravel/ai/pull/1216
* \[1.x\] Keep the text of every step in a prompted response by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1222
* \[1.x\] Keep every tool call of a streamed Ollama reply by [@EzzalddeenAli](https://github.com/EzzalddeenAli) in https://github.com/laravel/ai/pull/1218
* \[1.x\] Run catch callbacks when a broadcast agent job fails by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1223
* \[1.x\] Allow overriding OpenAI image moderation through provider options by [@efrain-salas](https://github.com/efrain-salas) in https://github.com/laravel/ai/pull/1226
* \[1.x\] Report a sub-agent that throws as a failed tool call by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1228
* Continue stored Gemini interactions with previous_interaction_id by [@muhammetsafak](https://github.com/muhammetsafak) in https://github.com/laravel/ai/pull/1189
* \[1.x\] Let apps generate a conversation's title the way the package does by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1229
* Reuse the Anthropic code execution container across tool loop steps by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/1213

### New Contributors

* [@crojasaragonez](https://github.com/crojasaragonez) made their first contribution in https://github.com/laravel/ai/pull/1231
* [@andreilungeanu](https://github.com/andreilungeanu) made their first contribution in https://github.com/laravel/ai/pull/1216
* [@EzzalddeenAli](https://github.com/EzzalddeenAli) made their first contribution in https://github.com/laravel/ai/pull/1218
* [@efrain-salas](https://github.com/efrain-salas) made their first contribution in https://github.com/laravel/ai/pull/1226
* [@muhammetsafak](https://github.com/muhammetsafak) made their first contribution in https://github.com/laravel/ai/pull/1189

**Full Changelog**: https://github.com/laravel/ai/compare/v1.4.0...v1.4.1

## [v1.4.0](https://github.com/laravel/ai/compare/v1.3.0...v1.4.0) - 2026-11-09

### What's Changed

* Bump vite from 8.1.3 to 8.3.5 in /workbench by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/ai/pull/1166
* Preserve input order for batch embeddings from OpenAI by [@paulinevos](https://github.com/paulinevos) in https://github.com/laravel/ai/pull/1172
* Skip credit pattern matching when the error message is not a string by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/ai/pull/1157
* \[1.x\] Report the stored message ids in RUN_FINISHED metadata by [@MohannadElemary](https://github.com/MohannadElemary) in https://github.com/laravel/ai/pull/1165
* Update Mistral models to latest versions by [@GeorgeBetts](https://github.com/GeorgeBetts) in https://github.com/laravel/ai/pull/1173
* Add handling for OpenAI insufficient credits and quota errors by [@grzegorczykp](https://github.com/grzegorczykp) in https://github.com/laravel/ai/pull/1174
* Expose the raw HTTP response on classification responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1178
* Expose the raw HTTP response on embeddings responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1181
* Expose the raw HTTP response on transcription responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1180
* Expose the raw HTTP response on image responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1179
* Expose the raw HTTP response on reranking responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1182
* Rebuild a resumed turn's content from its merged steps by [@TPSJASPER](https://github.com/TPSJASPER) in https://github.com/laravel/ai/pull/1162
* \[1.x\] Let agent fakes resume tool approvals by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/1190
* Run Anthropic tool calls when the message ends with end_turn by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/ai/pull/1188
* Pin hosts with a trailing dot as written in the URL by [@dwivedianuj9118](https://github.com/dwivedianuj9118) in https://github.com/laravel/ai/pull/1193
* \[1.x\] Let agents recover from tool failures by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/1191
* Join streamed text across Anthropic pause_turn continuations by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/ai/pull/1186
* Report conversation title generation as an agent run by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1203
* Accept array criteria on boolean questions sent to OpenAI decisions by [@Taldres](https://github.com/Taldres) in https://github.com/laravel/ai/pull/1202
* Broadcast provider stream errors under a fixed name by [@crishoj](https://github.com/crishoj) in https://github.com/laravel/ai/pull/1208
* Send OpenAI custom voices as an object by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/ai/pull/1212
* Run OpenAI-compatible tool calls sent without an index or finished with stop by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1192

### New Contributors

* [@MohannadElemary](https://github.com/MohannadElemary) made their first contribution in https://github.com/laravel/ai/pull/1165
* [@grzegorczykp](https://github.com/grzegorczykp) made their first contribution in https://github.com/laravel/ai/pull/1174
* [@TPSJASPER](https://github.com/TPSJASPER) made their first contribution in https://github.com/laravel/ai/pull/1162
* [@dwivedianuj9118](https://github.com/dwivedianuj9118) made their first contribution in https://github.com/laravel/ai/pull/1193

**Full Changelog**: https://github.com/laravel/ai/compare/v1.3.0...v1.4.0

## [v1.3.0](https://github.com/laravel/ai/compare/v1.2.3...v1.3.0) - 2026-10-19

### What's Changed

* Bump source-map-js from 1.2.1 to 1.2.2 in /workbench by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/ai/pull/1142
* Encode file and store IDs as a single URL path segment by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1140
* Bump shivammathur/setup-php from 2.37.2 to 2.40.0 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/ai/pull/1148
* Fix HTML escaping in image responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1149
* Bound shared $ref expansion in the schema normalizer by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1145
* \[1.x\] Separate text blocks around server tools in Anthropic responses by [@rejaulalomkhan](https://github.com/rejaulalomkhan) in https://github.com/laravel/ai/pull/1143
* Narrow the prompt return type for structured output agents by [@AbdelrhmanSaid](https://github.com/AbdelrhmanSaid) in https://github.com/laravel/ai/pull/1138
* \[1.x\] Preserve raw HTTP responses on stored and retrieved files by [@rejaulalomkhan](https://github.com/rejaulalomkhan) in https://github.com/laravel/ai/pull/1146
* Fix Gemini file search metadata filters by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1144
* Limit the size of fetched remote files by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1139
* Open a rebuilt Gemini turn with its thought step by [@gostavo9911](https://github.com/gostavo9911) in https://github.com/laravel/ai/pull/1150

### New Contributors

* [@rejaulalomkhan](https://github.com/rejaulalomkhan) made their first contribution in https://github.com/laravel/ai/pull/1143
* [@AbdelrhmanSaid](https://github.com/AbdelrhmanSaid) made their first contribution in https://github.com/laravel/ai/pull/1138
* [@gostavo9911](https://github.com/gostavo9911) made their first contribution in https://github.com/laravel/ai/pull/1150

**Full Changelog**: https://github.com/laravel/ai/compare/v1.2.3...v1.3.0

## [v1.2.3](https://github.com/laravel/ai/compare/v1.2.2...v1.2.3) - 2026-10-15

### What's Changed

* Keep conversation models non-incrementing on Laravel 12 by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/ai/pull/1137
* Classify image attachments with TypeSafe and OpenRouter by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1134

**Full Changelog**: https://github.com/laravel/ai/compare/v1.2.2...v1.2.3

## [v1.2.2](https://github.com/laravel/ai/compare/v1.2.1...v1.2.2) - 2026-10-14

### What's Changed

* \[1.x\] Run structured sub-agents unstreamed when the parent streams by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1117
* Add classification to the OpenAI-compatible provider by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1128
* Dispatch failure events for model operations by [@edgrosvenor](https://github.com/edgrosvenor) in https://github.com/laravel/ai/pull/1090
* Remove security policy in favor of the org-wide default by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1132
* Keep the call id on a failed turn's interrupted tool result by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1133

### New Contributors

* [@edgrosvenor](https://github.com/edgrosvenor) made their first contribution in https://github.com/laravel/ai/pull/1090

**Full Changelog**: https://github.com/laravel/ai/compare/v1.2.1...v1.2.2

## [v1.2.1](https://github.com/laravel/ai/compare/v1.2.0...v1.2.1) - 2026-10-12

### What's Changed

* Keep CopyFile from copying directories by [@yognevoy](https://github.com/yognevoy) in https://github.com/laravel/ai/pull/1109
* Replay OpenRouter reasoning details in tool loops by [@CamilleScholtz](https://github.com/CamilleScholtz) in https://github.com/laravel/ai/pull/1110
* Add Stop middleware to end agent runs early by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1072
* Decode structured output with unescaped quotes in object keys by [@augusto-dmh](https://github.com/augusto-dmh) in https://github.com/laravel/ai/pull/1111
* Fix terminal Responses API stream handling by [@Marwzoor](https://github.com/Marwzoor) in https://github.com/laravel/ai/pull/1113
* Use OpenRouter images endpoint for image generation by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1116
* \[1.x\] Use Ollama's native embedding dimensions when none are configured by [@medilies](https://github.com/medilies) in https://github.com/laravel/ai/pull/1115
* Retry once after a short Retry-After before failing over by [@augusto-dmh](https://github.com/augusto-dmh) in https://github.com/laravel/ai/pull/1112

### New Contributors

* [@augusto-dmh](https://github.com/augusto-dmh) made their first contribution in https://github.com/laravel/ai/pull/1111
* [@Marwzoor](https://github.com/Marwzoor) made their first contribution in https://github.com/laravel/ai/pull/1113
* [@medilies](https://github.com/medilies) made their first contribution in https://github.com/laravel/ai/pull/1115

**Full Changelog**: https://github.com/laravel/ai/compare/v1.2.0...v1.2.1

## [v1.2.0](https://github.com/laravel/ai/compare/v1.1.0...v1.2.0) - 2026-10-07

### What's Changed

* Keep structured output format when provider options set output_config by [@kachelle](https://github.com/kachelle) in https://github.com/laravel/ai/pull/1105
* Add OpenAI Decisions classification with image attachments by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1106
* fix: Fix structured output for Bedrock models without forced tool choice by [@cwilsn](https://github.com/cwilsn) in https://github.com/laravel/ai/pull/1104
* Update Anthropic model defaults and skip sampling params on Claude 4.7+ by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1107

### New Contributors

* [@cwilsn](https://github.com/cwilsn) made their first contribution in https://github.com/laravel/ai/pull/1104

**Full Changelog**: https://github.com/laravel/ai/compare/v1.1.0...v1.2.0

## [v1.1.0](https://github.com/laravel/ai/compare/v1.0.1...v1.1.0) - 2026-10-05

### What's Changed

* Skip provider tools the provider does not support by [@yognevoy](https://github.com/yognevoy) in https://github.com/laravel/ai/pull/1080
* Support self-hosted Laya through the TypeSafe driver by [@mysticseagull](https://github.com/mysticseagull) in https://github.com/laravel/ai/pull/1081
* \[1.x\] Add Cohere text generation support by [@mssayari](https://github.com/mssayari) in https://github.com/laravel/ai/pull/1078
* Share the provider capability check in AiManager by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1064
* Document Boost and Laravel MCP 1.0 upgrade requirements by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1087
* Update provider default models to the latest releases by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1095
* Add Agent Skills support by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1054
* Allow built-in tools to require approval by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1097
* Send web search location to OpenRouter by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1098
* Add Azure tool search and Groq web search and code execution by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1099
* Add a MoveFile filesystem tool by [@yognevoy](https://github.com/yognevoy) in https://github.com/laravel/ai/pull/1092
* fix: resolve stateless OpenAI file search replay by [@owenvoke](https://github.com/owenvoke) in https://github.com/laravel/ai/pull/1089
* \[ 1.x \] Fix: Stop an edited useChat user message from being replaced by the assistant reply message by [@vinitkadam03](https://github.com/vinitkadam03) in https://github.com/laravel/ai/pull/1076
* Add HasSkills contract that gives agents the LoadSkill tool by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1102
* Send ElevenLabs query parameters in the query string by [@Taldres](https://github.com/Taldres) in https://github.com/laravel/ai/pull/1103

### New Contributors

* [@mysticseagull](https://github.com/mysticseagull) made their first contribution in https://github.com/laravel/ai/pull/1081
* [@owenvoke](https://github.com/owenvoke) made their first contribution in https://github.com/laravel/ai/pull/1089
* [@Taldres](https://github.com/Taldres) made their first contribution in https://github.com/laravel/ai/pull/1103

**Full Changelog**: https://github.com/laravel/ai/compare/v1.0.1...v1.1.0

## [v1.0.1](https://github.com/laravel/ai/compare/v1.0.0...v1.0.1) - 2026-09-29

### What's Changed

* Remove unused and redundant provider code by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1063
* Announce a tool call before its approval request by [@SantosVilanculos](https://github.com/SantosVilanculos) in https://github.com/laravel/ai/pull/1070
* Share local and stored file content through traits by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1066
* Add Ai::build() for on-demand provider configuration by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1071
* Add a Collection decide macro for choosing an item by [@taylorotwell](https://github.com/taylorotwell) in https://github.com/laravel/ai/pull/1073
* Migration from Mockery to Double by [@jasonmccreary](https://github.com/jasonmccreary) in https://github.com/laravel/ai/pull/1061
* Improve remote file fetching by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1082
* Settle pending calls for tools that cannot request approval by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1083

### New Contributors

* [@SantosVilanculos](https://github.com/SantosVilanculos) made their first contribution in https://github.com/laravel/ai/pull/1070
* [@jasonmccreary](https://github.com/jasonmccreary) made their first contribution in https://github.com/laravel/ai/pull/1061

**Full Changelog**: https://github.com/laravel/ai/compare/v1.0.0...v1.0.1

## [v1.0.0](https://github.com/laravel/ai/compare/v0.11.2...v1.0.0) - 2026-09-23

### What's Changed

* Sync Base Brance by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/898
* Sync 0.x by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/907
* Sync 0.x by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/916
* Sync 0.x by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/922
* Add withProviderOptions support to the image builder by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/899
* Add withProviderOptions support to the audio builder by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/900
* Add withProviderOptions support to the reranking builder by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/901
* Add an ai_sdk_extra_headers provider option for custom HTTP headers by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/904
* Add AG-UI protocol streaming by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/913
* Rename Agent User Interaction protocol by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/948
* Allow runtime tool overrides via withTools by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/956
* \[1.x\] Stop proxies buffering native streamed responses by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/960
* \[1.x\] Add a continueOrStart() shortcut by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/962
* \[1.x\] Report the conversation rows a turn wrote by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/961
* Scope continueLastConversation to the agent by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/972
* \[1.x\] Report the persisted message id on RUN_FINISHED by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/976
* \[1.x\] Report how a tool call ended on TOOL_CALL_RESULT by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/977
* Support hosted code execution as a provider tool by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/970
* Exclude cached tokens from the reported prompt token count on the Groq and OpenAI-compatible providers by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/909
* Accept every storable image type in OpenAI image edits by [@saifulferoz](https://github.com/saifulferoz) in https://github.com/laravel/ai/pull/893
* Fix Gemini file import operation handling by [@drewmt](https://github.com/drewmt) in https://github.com/laravel/ai/pull/821
* \[1.x\] Report the prompt's stored row on RUN_FINISHED by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/989
* \[1.x\] Report a step's text as one message, not one per content block by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/988
* \[0.x\] Combine streamed text by step rather than by message ID by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/987
* \[1.x\] Persist the reasoning a turn produced by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/975
* \[1.x\] Report why a resume was rejected on RUN_ERROR by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/978
* \[0.x\] Add conversation pagination by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/990
* \[0.x\] Persist the sources a streamed answer cited by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/991
* Simplify provider options and stream protocol plumbing by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/963
* Convert AG-UI run input into agent chat input by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/964
* \[0.x\] Expose the tool calls a paused conversation is waiting on by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/992
* \[0.x\] Expose whether a conversation belongs to a participant by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/993
* Add AG-UI approval interrupts and snapshot hydration to streams by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/965
* \[1.x\] Wrap each generation step in agent middleware by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/979
* \[1.x\] Thread request timeouts through reranking, image, and transcription by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/994
* Stream sub-agent activity by default by [@gracjankubicki](https://github.com/gracjankubicki) in https://github.com/laravel/ai/pull/802
* Read Cohere Bedrock embeddings input token count from response header by [@serpentblade](https://github.com/serpentblade) in https://github.com/laravel/ai/pull/914
* Read the cumulative usage reported on Anthropic message_delta by [@goatrenterguy](https://github.com/goatrenterguy) in https://github.com/laravel/ai/pull/996
* Fix xAI and OpenRouter dropping filename for unnamed documents by [@yognevoy](https://github.com/yognevoy) in https://github.com/laravel/ai/pull/1001
* Add OpenRouter reranking support by [@ilogus](https://github.com/ilogus) in https://github.com/laravel/ai/pull/999
* Unescape slashes when encoding structured MCP tool output by [@yognevoy](https://github.com/yognevoy) in https://github.com/laravel/ai/pull/997
* feat: add audio input for OpenRouter by [@davidafsoty](https://github.com/davidafsoty) in https://github.com/laravel/ai/pull/998
* Make the AWS SDK an optional dependency of the Bedrock provider by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1003
* \[1.x\] Store a user message before a provider is chosen by [@pascalbaljet](https://github.com/pascalbaljet) in https://github.com/laravel/ai/pull/1005
* Replay earlier tool steps ahead of a paused step's provider blocks by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/995
* fix(anthropic): report thinking tokens in usage by [@DGarbs51](https://github.com/DGarbs51) in https://github.com/laravel/ai/pull/1006
* Hoist every top level Gemini request field out of generationConfig by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1015
* Use PHP_EOL for multi-line string assertion in test by [@GeorgeBetts](https://github.com/GeorgeBetts) in https://github.com/laravel/ai/pull/1016
* Add coverage for cached and reasoning tokens in xAI response usage by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/1008
* Add coverage for the cache token counters on Anthropic responses by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/1009
* Add support for inline document attachment for Mistral Provider by [@GeorgeBetts](https://github.com/GeorgeBetts) in https://github.com/laravel/ai/pull/1017
* \[1.x\] Return all generated images from xAI when `n` is greater than one by [@mssayari](https://github.com/mssayari) in https://github.com/laravel/ai/pull/1019
* Populate response reasoning on non-streamed prompts by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1020
* Report inclusive input and output tokens on the usage value object by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1021
* Add TypeSafe AI classification by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1010
* Remove the ai_sdk_extra_headers provider option by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1026
* Preserve Gemini thought signatures across persisted tool conversations by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/837
* \[1.x\] Report usage on audio responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1029
* \[1.x\] Report embeddings usage as a usage object by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1028
* Retain OpenAI replay blocks regardless of the store setting by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1034
* \[1.x\] Split text-only usage counts into a TextUsage subclass by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1030
* \[1.x\] Report image token details on image responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1024
* \[1.x\] Report the transcribed audio duration on transcription responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1025
* \[1.x\] Report usage on reranking responses by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1027
* Store conversation turns as steps by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1035
* Replay provider reasoning state only within the open turn by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1036
* Persist provider-hosted tool calls on each step by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1032
* Add OpenRouter file gateway by [@bram-pkg](https://github.com/bram-pkg) in https://github.com/laravel/ai/pull/1043
* Resolve approval results without matching the paused turn's participant by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1046
* Fold an approved resume into the turn it paused on by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1045
* Add OpenRouter classification gateway by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1044
* Replace the turn's approval timestamp with a message status column by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1050
* Keep an OpenAI function call item id only beside its reasoning by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1052
* Persist the steps a turn completed before it failed by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1051
* Add a decide string macro for boolean classification by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1049
* Move Gemini to the Interactions API by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1056
* Default OpenAI to GPT-6 and Anthropic smartest to Opus 5.5 by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1058
* Add the 1.0 upgrade guide by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/1002

### New Contributors

* [@pascalbaljet](https://github.com/pascalbaljet) made their first contribution in https://github.com/laravel/ai/pull/960
* [@saifulferoz](https://github.com/saifulferoz) made their first contribution in https://github.com/laravel/ai/pull/893
* [@goatrenterguy](https://github.com/goatrenterguy) made their first contribution in https://github.com/laravel/ai/pull/996
* [@yognevoy](https://github.com/yognevoy) made their first contribution in https://github.com/laravel/ai/pull/1001
* [@ilogus](https://github.com/ilogus) made their first contribution in https://github.com/laravel/ai/pull/999
* [@davidafsoty](https://github.com/davidafsoty) made their first contribution in https://github.com/laravel/ai/pull/998
* [@GeorgeBetts](https://github.com/GeorgeBetts) made their first contribution in https://github.com/laravel/ai/pull/1016
* [@mssayari](https://github.com/mssayari) made their first contribution in https://github.com/laravel/ai/pull/1019
* [@bram-pkg](https://github.com/bram-pkg) made their first contribution in https://github.com/laravel/ai/pull/1043

**Full Changelog**: https://github.com/laravel/ai/compare/v0.11.2...v1.0.0

## [v0.11.2](https://github.com/laravel/ai/compare/v0.11.1...v0.11.2) - 2026-09-03

### What's Changed

* Copy uploaded files to a managed temp path so their contents survive the request by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/959
* Preserve tool result failure status across conversations by [@drewmt](https://github.com/drewmt) in https://github.com/laravel/ai/pull/812
* Fix invalid Mistral cheapest text model default by [@kachelle](https://github.com/kachelle) in https://github.com/laravel/ai/pull/980

### New Contributors

* [@drewmt](https://github.com/drewmt) made their first contribution in https://github.com/laravel/ai/pull/812

**Full Changelog**: https://github.com/laravel/ai/compare/v0.11.1...v0.11.2

## [v0.11.1](https://github.com/laravel/ai/compare/v0.11.0...v0.11.1) - 2026-09-02

### What's Changed

* Align the Vercel UI message stream with the data stream protocol by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/906
* Allow caching embeddings individually by [@timacdonald](https://github.com/timacdonald) in https://github.com/laravel/ai/pull/905
* Add v0.11 upgrade guide by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/897
* Fix Vercel provider tool events and finish reasons by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/921
* Emit citation events for Gemini grounding results while streaming by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/912
* Emit citation events for xAI web search results while streaming by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/911
* Add audio (TTS) support to the Mistral provider by [@SanderMuller](https://github.com/SanderMuller) in https://github.com/laravel/ai/pull/926
* Fail over on Groq's flex tier capacity exceeded status code by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/925
* Honor the Strict attribute for structured output on the Groq, Mistral, OpenAI-compatible, and OpenRouter providers by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/923
* Add explicit prompt cache breakpoints for Anthropic and Bedrock by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/869
* Exclude cached tokens from the reported prompt token count on the OpenRouter provider by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/924
* Update default provider models by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/951
* Store uploaded files from their path instead of base64 encoding them by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/ai/pull/945
* Fetch and inline remote image, document, and audio attachments for the Gemini provider by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/927
* Return null for a remote file mime type when the response declares no content type by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/953
* Send the ElevenLabs transcription language hint as the documented language_code field by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/954
* Map the Mistral model_length and error finish reasons to Length and Error by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/955
* Added Bedrock Reranking Gateway by [@F1nnG](https://github.com/F1nnG) in https://github.com/laravel/ai/pull/949
* Emit citation events for OpenAI web search results while streaming by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/910
* Document agents and provider tools in tools method docblocks by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/958
* Support validating tool request arguments by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/968
* Document attaching MCP servers to agents by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/971

**Full Changelog**: https://github.com/laravel/ai/compare/v0.11.0...v0.11.1

## [v0.11.0](https://github.com/laravel/ai/compare/v0.10.3...v0.11.0) - 2026-08-19

### What's Changed

* Add coverage for persisting provider content blocks on paused turns by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/861
* Add coverage for storing generated audio on a filesystem disk by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/863
* Add coverage for storing a generated image on a filesystem disk by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/862
* Trigger failover when a provider connection fails by [@JVillator0](https://github.com/JVillator0) in https://github.com/laravel/ai/pull/781
* Fail over on transient gateway and Cloudflare upstream errors, not only 503 by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/810
* Execute `then(...)` callback when faking the queued generation of transcription/image/audio/embeddings by [@gdebrauwer](https://github.com/gdebrauwer) in https://github.com/laravel/ai/pull/797
* Add web search support to the xAI provider by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/857
* Add transcription support to the OpenAI-compatible provider by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/858
* Add transcription support to the Groq provider by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/868
* Fail over when Anthropic rejects a request for hitting a usage limit by [@oddvalue](https://github.com/oddvalue) in https://github.com/laravel/ai/pull/864
* Reconstruct S3 document attachments in File::fromArray by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/878
* Handle Mistral responses that return content as a list of blocks by [@lazerg](https://github.com/lazerg) in https://github.com/laravel/ai/pull/866
* Reset text part state after TextEnd in Responses API streams by [@chrisnetonline](https://github.com/chrisnetonline) in https://github.com/laravel/ai/pull/854
* Fix OpenAI gateway dropping cache write tokens from usage by [@aqu1les](https://github.com/aqu1les) in https://github.com/laravel/ai/pull/846
* Add hosted tool search via ToolSearch tool and stateless output replay (OpenAI + Anthropic) by [@behzadsp](https://github.com/behzadsp) in https://github.com/laravel/ai/pull/697
* Repair unknown local tool calls by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/859
* Make stream errors throw instead of silently ending the run by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/870
* Thread one invocation id through an entire agent run by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/871
* Report tool invocations through a run context by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/872
* Report each generation step through the run context by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/873
* Report tool failures and how long a tool ran by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/874
* Link an agent invoked as a tool back to its parent by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/875
* Report a run's terminal failure by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/876
* Filter partially-orphaned tool calls when replaying conversation history by [@filipposallemi](https://github.com/filipposallemi) in https://github.com/laravel/ai/pull/758
* \[BUG\] \[0.x\] Sum streamed usage across tool-call steps in all provider gateways by [@mo-inkhan](https://github.com/mo-inkhan) in https://github.com/laravel/ai/pull/698
* Map Anthropic refusal and model_context_window_exceeded stop reasons by [@egantz](https://github.com/egantz) in https://github.com/laravel/ai/pull/881
* Update Gemini default text model to gemini-3.7-flash by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/887
* Keep the MCP request bound while converting generator results by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/888
* Add support for the OpenRouter web fetch server tool by [@CamilleScholtz](https://github.com/CamilleScholtz) in https://github.com/laravel/ai/pull/889
* Send text/plain for all text document sources on Anthropic by [@calrloco](https://github.com/calrloco) in https://github.com/laravel/ai/pull/886
* Fail over on Anthropic transient gateway and Cloudflare errors by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/884
* Strip markdown code fences from OpenAI-compatible structured output by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/879
* Add file search support to the xAI provider by [@timmcleod](https://github.com/timmcleod) in https://github.com/laravel/ai/pull/894
* Added assertPromptedTimes test method by [@F1nnG](https://github.com/F1nnG) in https://github.com/laravel/ai/pull/891
* Surface Anthropic web fetch citations on the response by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/892
* Exclude DeepSeek cache-hit tokens from the reported prompt token count by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/896

### New Contributors

* [@gdebrauwer](https://github.com/gdebrauwer) made their first contribution in https://github.com/laravel/ai/pull/797
* [@oddvalue](https://github.com/oddvalue) made their first contribution in https://github.com/laravel/ai/pull/864
* [@lazerg](https://github.com/lazerg) made their first contribution in https://github.com/laravel/ai/pull/866
* [@chrisnetonline](https://github.com/chrisnetonline) made their first contribution in https://github.com/laravel/ai/pull/854
* [@aqu1les](https://github.com/aqu1les) made their first contribution in https://github.com/laravel/ai/pull/846
* [@behzadsp](https://github.com/behzadsp) made their first contribution in https://github.com/laravel/ai/pull/697
* [@filipposallemi](https://github.com/filipposallemi) made their first contribution in https://github.com/laravel/ai/pull/758
* [@mo-inkhan](https://github.com/mo-inkhan) made their first contribution in https://github.com/laravel/ai/pull/698
* [@egantz](https://github.com/egantz) made their first contribution in https://github.com/laravel/ai/pull/881
* [@CamilleScholtz](https://github.com/CamilleScholtz) made their first contribution in https://github.com/laravel/ai/pull/889
* [@calrloco](https://github.com/calrloco) made their first contribution in https://github.com/laravel/ai/pull/886
* [@F1nnG](https://github.com/F1nnG) made their first contribution in https://github.com/laravel/ai/pull/891

**Full Changelog**: https://github.com/laravel/ai/compare/v0.10.3...v0.11.0

## [v0.10.3](https://github.com/laravel/ai/compare/v0.10.2...v0.10.3) - 2026-08-06

### What's Changed

* Change minimum required AWS SDK version by [@stevencsimpson](https://github.com/stevencsimpson) in https://github.com/laravel/ai/pull/808
* Add Vercel protocol coverage for text and reasoning stream events by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/845
* Add Gemini tool-loop coverage for thought signature preservation by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/834
* Azure OpenAI - Add web search support by [@jesse-bos](https://github.com/jesse-bos) in https://github.com/laravel/ai/pull/843
* Parse Cohere Embed v4's type-keyed embeddings shape on Bedrock by [@serpentblade](https://github.com/serpentblade) in https://github.com/laravel/ai/pull/725
* Expose raw http response in model API response by [@dumbbellcode](https://github.com/dumbbellcode) in https://github.com/laravel/ai/pull/714
* Add embeddings support to the OpenAI-compatible provider by [@ademola-emmanuel](https://github.com/ademola-emmanuel) in https://github.com/laravel/ai/pull/841
* Add Vercel protocol coverage for citation, error, and default tool error parts by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/849
* Support custom HTTP headers via provider connection config by [@AngadSethi](https://github.com/AngadSethi) in https://github.com/laravel/ai/pull/838
* Run the test suite in parallel by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/851
* Preserve header casing when merging configured headers by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/852

### New Contributors

* [@stevencsimpson](https://github.com/stevencsimpson) made their first contribution in https://github.com/laravel/ai/pull/808
* [@jesse-bos](https://github.com/jesse-bos) made their first contribution in https://github.com/laravel/ai/pull/843
* [@serpentblade](https://github.com/serpentblade) made their first contribution in https://github.com/laravel/ai/pull/725
* [@AngadSethi](https://github.com/AngadSethi) made their first contribution in https://github.com/laravel/ai/pull/838

**Full Changelog**: https://github.com/laravel/ai/compare/v0.10.2...v0.10.3

## [v0.10.2](https://github.com/laravel/ai/compare/v0.10.1...v0.10.2) - 2026-07-28

### What's Changed

* Preserve conversation title language by [@yuters](https://github.com/yuters) in https://github.com/laravel/ai/pull/814
* Bump actions/checkout from 7.0.0 to 7.0.1 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/ai/pull/830
* Fix Anthropic structured output rejecting JSON Schema constraints by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/718
* Bump postcss from 8.5.16 to 8.5.23 in /workbench by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/ai/pull/831
* Fix colliding embeddings cache keys for distinct string batches by [@ademola-emmanuel](https://github.com/ademola-emmanuel) in https://github.com/laravel/ai/pull/832
* Replace deprected DeepSeek model  name with deepseek-v4-flash by [@peter-nassef](https://github.com/peter-nassef) in https://github.com/laravel/ai/pull/829
* Fix: SimilaritySearch tool output with additional JSON flags (for other languages) by [@yuters](https://github.com/yuters) in https://github.com/laravel/ai/pull/820

### New Contributors

* [@yuters](https://github.com/yuters) made their first contribution in https://github.com/laravel/ai/pull/814
* [@ademola-emmanuel](https://github.com/ademola-emmanuel) made their first contribution in https://github.com/laravel/ai/pull/832
* [@peter-nassef](https://github.com/peter-nassef) made their first contribution in https://github.com/laravel/ai/pull/829

**Full Changelog**: https://github.com/laravel/ai/compare/v0.10.1...v0.10.2

## [v0.10.1](https://github.com/laravel/ai/compare/v0.10.0...v0.10.1) - 2026-07-21

* \[0.x\] Update .gitattributes by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/806
* Update Gemini default models by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/807

## [v0.10.0](https://github.com/laravel/ai/compare/v0.9.1...v0.10.0) - 2026-07-21

* Add Rector and Laravel Rector, apply automated refactors by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/784
* Support multimodal for Gemini and VoyageAI by [@paulinevos](https://github.com/paulinevos) in https://github.com/laravel/ai/pull/798
* Bedrock: support cross-account AssumeRole credential provider by [@amjosuesanchez](https://github.com/amjosuesanchez) in https://github.com/laravel/ai/pull/566
* Add summarize macro for text summarization by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/800
* Add human-in-the-loop by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/773
* Store conversation participants polymorphically by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/795

## [v0.9.1](https://github.com/laravel/ai/compare/v0.9.0...v0.9.1) - 2026-07-14

### What's Changed

* Remove dead dall-e-3 image integration dataset by [@mrdzen](https://github.com/mrdzen) in https://github.com/laravel/ai/pull/779
* Forward attachment provider options to OpenAI text generation requests by [@mrdzen](https://github.com/mrdzen) in https://github.com/laravel/ai/pull/768
* Add tool choice support for Gemini, OpenAI, and Anthropic by [@JVillator0](https://github.com/JVillator0) in https://github.com/laravel/ai/pull/780
* Add tests for the image portrait and custom size helpers by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/783
* Add interactive agent console command for the workbench by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/786
* Add web fetch tool coverage for the Anthropic provider by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/792
* \[0.x\] Validate blank base64 input consistently across file classes by [@Button99](https://github.com/Button99) in https://github.com/laravel/ai/pull/788
* Add coverage for iterating the embeddings response by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/790
* Add web search user location coverage for the Anthropic provider by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/791
* Fix`TextDelta::combine` glues multi-step streamed text together mid-sentence by [@crishoj](https://github.com/crishoj) in https://github.com/laravel/ai/pull/789
* Fix empty Bedrock stream content blocks by [@iAmKevinMcKee](https://github.com/iAmKevinMcKee) in https://github.com/laravel/ai/pull/785

### New Contributors

* [@crishoj](https://github.com/crishoj) made their first contribution in https://github.com/laravel/ai/pull/789
* [@iAmKevinMcKee](https://github.com/iAmKevinMcKee) made their first contribution in https://github.com/laravel/ai/pull/785

**Full Changelog**: https://github.com/laravel/ai/compare/v0.9.0...v0.9.1

## [v0.9.0](https://github.com/laravel/ai/compare/v0.8.1...v0.9.0) - 2026-07-07

* Add missing return type generics to embeddings and reranking responses by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/701
* Allow disabling the embeddings cache per request by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/706
* Bump shivammathur/setup-php from 2.37.1 to 2.37.2 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/ai/pull/708
* Use native Anthropic structured outputs by default by [@paix26875](https://github.com/paix26875) in https://github.com/laravel/ai/pull/707
* Add collection generics to TextResponse properties by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/709
* Merge all plain-object anyOf branches instead of keeping only the first by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/703
* Add file and store support for Azure OpenAI by [@markusjwetzel](https://github.com/markusjwetzel) in https://github.com/laravel/ai/pull/676
* Add collection generics to AssistantMessage toolCalls by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/720
* Extract recursive tool loop into TextGenerationLoop and convert OpenAI by [@vinitkadam03](https://github.com/vinitkadam03) in https://github.com/laravel/ai/pull/652
* Add collection generics to ToolResultMessage toolResults by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/735
* Migrate Anthropic gateway to StepTextGateway via TextGenerationLoop by [@vinitkadam03](https://github.com/vinitkadam03) in https://github.com/laravel/ai/pull/726
* Migrate xAI gateway to StepTextGateway via TextGenerationLoop by [@vinitkadam03](https://github.com/vinitkadam03) in https://github.com/laravel/ai/pull/728
* Migrate Groq gateway to StepTextGateway via TextGenerationLoop by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/729
* Convert Ollama text gateway to TextGenerationLoop by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/730
* Convert DeepSeek to TextGenerationLoop and StepTextGateway by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/731
* Convert Gemini gateway to the shared TextGenerationLoop by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/732
* Convert OpenRouter text gateway to TextGenerationLoop by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/733
* Convert Mistral to TextGenerationLoop by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/736
* Migrate Bedrock text gateway onto TextGenerationLoop by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/734
* Support native anyOf schemas by [@dbpolito](https://github.com/dbpolito) in https://github.com/laravel/ai/pull/710
* Inline single-use step traits into Gemini and OpenRouter gateways by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/741
* Add collection generics to streamed agent response events by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/744
* Add collection generics to image, transcription, and meta responses by [@dfinchenko](https://github.com/dfinchenko) in https://github.com/laravel/ai/pull/745
* Bump actions/checkout from 6.0.3 to 7.0.0 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/ai/pull/747
* Route top-level Ollama provider options out of the options object by [@cjmcintyre](https://github.com/cjmcintyre) in https://github.com/laravel/ai/pull/722
* Remove redundant global use statements in OpenRouter transcription test by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/751
* Add withProviderOptions() to storable files by [@mohali-id](https://github.com/mohali-id) in https://github.com/laravel/ai/pull/717
* Add filesystem tools for AI agents by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/651
* Fix stored tool conversation replay order by [@gracjankubicki](https://github.com/gracjankubicki) in https://github.com/laravel/ai/pull/621
* fix: strip markdown code fences from structured output before decoding by [@vaishnavyogesh](https://github.com/vaishnavyogesh) in https://github.com/laravel/ai/pull/754
* Add web search and citation support to OpenRouterProvider by [@pietervanleuven](https://github.com/pietervanleuven) in https://github.com/laravel/ai/pull/738
* Default Anthropic text model to Claude Sonnet 5 by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/756
* Standardize withProviderOptions across the provider option API by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/753
* Add Workbench setup with a chat example for manual testing by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/762
* Fix OpenRouter test for new provider options API by [@mrdzen](https://github.com/mrdzen) in https://github.com/laravel/ai/pull/766
* Add configurable OpenAI-compatible provider by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/742
* Add WithoutBroadcasting attribute to skip oversized stream events by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/752
* Support PHPStan static analysis at level 2 by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/755
* Remove TextGateway contract in favor of StepTextGateway by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/743

**Full Changelog**: https://github.com/laravel/ai/compare/v0.8.1...v0.9.0

## [v0.8.1](https://github.com/laravel/ai/compare/v0.8.0...v0.8.1) - 2026-06-10

### What's Changed

* Normalize MCP tool schemas into the deserializable JSON Schema subset by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/696

**Full Changelog**: https://github.com/laravel/ai/compare/v0.8.0...v0.8.1

## [v0.8.0](https://github.com/laravel/ai/compare/v0.7.2...v0.8.0) - 2026-06-08

### What's Changed

* Fix Mistral transcription requests by [@NoelDeMartin](https://github.com/NoelDeMartin) in https://github.com/laravel/ai/pull/671
* Bedrock support for remote s3 document  by [@dumbbellcode](https://github.com/dumbbellcode) in https://github.com/laravel/ai/pull/476
* Migrate OpenAI web_search_preview to web_search with provider options by [@SergiiKhrystenko](https://github.com/SergiiKhrystenko) in https://github.com/laravel/ai/pull/662
* Add Dependabot cooldown of 5 days by [@nunomaduro](https://github.com/nunomaduro) in https://github.com/laravel/ai/pull/685
* Enable Dependabot auto-merge by [@nunomaduro](https://github.com/nunomaduro) in https://github.com/laravel/ai/pull/687
* Add `contains` method to `QueuedAgentPrompt` by [@balboacodes](https://github.com/balboacodes) in https://github.com/laravel/ai/pull/678
* Recursively remove additionalProperties for Gemini tools by [@Edward144](https://github.com/Edward144) in https://github.com/laravel/ai/pull/682
* Fix transcription usage mapping for output tokens by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/637
* Fix ImageResponse::toHtml() data URI when image mime is null by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/677
* Pass the original prompt to AgentStreamed when a stream is short-circuited by [@FayazK](https://github.com/FayazK) in https://github.com/laravel/ai/pull/684
* Omit null header and multipart values for Laravel 13 compatibility by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/688
* Add MCP client and server tool support by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/655
* Bump actions/checkout from 6.0.2 to 6.0.3 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/ai/pull/692
* Support OpenAI Zero Data Retention via encrypted reasoning by [@Junveloper](https://github.com/Junveloper) in https://github.com/laravel/ai/pull/622

### New Contributors

* [@SergiiKhrystenko](https://github.com/SergiiKhrystenko) made their first contribution in https://github.com/laravel/ai/pull/662
* [@balboacodes](https://github.com/balboacodes) made their first contribution in https://github.com/laravel/ai/pull/678
* [@Edward144](https://github.com/Edward144) made their first contribution in https://github.com/laravel/ai/pull/682
* [@FayazK](https://github.com/FayazK) made their first contribution in https://github.com/laravel/ai/pull/684

**Full Changelog**: https://github.com/laravel/ai/compare/v0.7.2...v0.8.0

## [v0.7.2](https://github.com/laravel/ai/compare/v0.7.1...v0.7.2) - 2026-05-28

### What's Changed

* Revert "Apply model attribute and explicit model to all providers in a failover list" by [@taylorotwell](https://github.com/taylorotwell) in https://github.com/laravel/ai/pull/667
* Set claude-opus-4-8 as Anthropic's smartest text model by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/670

**Full Changelog**: https://github.com/laravel/ai/compare/v0.7.1...v0.7.2

## [v0.7.1](https://github.com/laravel/ai/compare/v0.7.0...v0.7.1) - 2026-05-26

### What's Changed

* Set gemini-3.5-flash as Gemini's smartest text model by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/640
* BedrockTextGateway: Add cache usage by [@liambenson](https://github.com/liambenson) in https://github.com/laravel/ai/pull/642
* Set invocation id on fake stream events by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/635
* Apply model attribute and explicit model to all providers in a failover list by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/633
* Add JSON_UNESCAPED_UNICODE to schema instruction encoding by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/644
* Updates deprecated gemini model to successor by [@nicolasbuch](https://github.com/nicolasbuch) in https://github.com/laravel/ai/pull/657
* Fix Gemini image generation when text part precedes image data by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/658
* Update deprecated Gemini default to gemini-3.5-flash by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/661

### New Contributors

* [@liambenson](https://github.com/liambenson) made their first contribution in https://github.com/laravel/ai/pull/642
* [@nicolasbuch](https://github.com/nicolasbuch) made their first contribution in https://github.com/laravel/ai/pull/657

**Full Changelog**: https://github.com/laravel/ai/compare/v0.7.0...v0.7.1

## [v0.7.0](https://github.com/laravel/ai/compare/v0.6.8...v0.7.0) - 2026-05-19

* Reject empty reranking document lists by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/563
* Support closure provider options in queued embeddings by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/562
* Add PHPStan by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/554
* Make OpenAI strict mode opt-in via Strict attribute by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/530
* Add providerOptions to Transcription API by [@ihxnnxs](https://github.com/ihxnnxs) in https://github.com/laravel/ai/pull/31
* Validate empty inputs across generation entry points by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/564
* Add CHANGELOG and update-changelog workflow by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/567
* Add unit test for Strict attribute by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/570
* Add test for Anthropic 529 overloaded response by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/574
* Document [@throws](https://github.com/throws) on Image::of() and Embeddings::for() by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/576
* Add test for structured agent without Strict sends strict false by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/573
* Add unit test for HandlesFailoverErrors trait by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/572
* Add tests for Anthropic insufficient credits patterns by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/575
* Retrieve conversation list from ConversationStore and agent trait by [@barryvdh](https://github.com/barryvdh) in https://github.com/laravel/ai/pull/236
* Pin GitHub Actions to commit SHAs and add Dependabot config by [@joetannenbaum](https://github.com/joetannenbaum) in https://github.com/laravel/ai/pull/579
* Add generic types to conversation model relationships by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/582
* Document [@throws](https://github.com/throws) on AzureOpenAiGateway::generateImage() by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/585
* Respect configured database connection in Conversation and ConversationMessage models by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/589
* Reject blank or non-string embeddings inputs by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/590
* Consistent provider key resolution in provider options  by [@dumbbellcode](https://github.com/dumbbellcode) in https://github.com/laravel/ai/pull/586
* Use consistent X generation wording by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/584
* Reject blank or non-string reranking documents by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/591
* Rehydrate attachments when loading conversation history by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/587
* Reject blank model or column in SimilaritySearch::usingModel by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/592
* Reject blank image size and quality by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/593
* Document [@throws](https://github.com/throws) RuntimeException on file content() methods by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/601
* Revert "Reject blank image size and quality" by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/603
* Reject blank path in LocalDocument and StoredDocument constructors by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/600
* Add tests for blank file path constructor validation by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/604
* Bump PHPStan to level 1 and fix type errors by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/608
* Throw InsufficientCreditsException for OpenRouter and DeepSeek credit errors by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/606
* Capture missing usage details across OpenAI-shaped providers by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/610
* Bump shivammathur/setup-php from 2.37.0 to 2.37.1 in the github-actions group by [@dependabot](https://github.com/dependabot)\[bot\] in https://github.com/laravel/ai/pull/615
* Reject blank URL in RemoteDocument, RemoteImage, and RemoteAudio constructors by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/613
* Pass `providerOptions` through to Bedrock Converse and capture reasoning content by [@Junveloper](https://github.com/Junveloper) in https://github.com/laravel/ai/pull/611
* Remove image+text restriction on openrouter image generation by [@Themodem](https://github.com/Themodem) in https://github.com/laravel/ai/pull/595
* Document [@throws](https://github.com/throws) LogicException on OpenAiGateway::generateTranscription by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/626

## [v0.6.8](https://github.com/laravel/ai/compare/v0.6.7...v0.6.8) - 2026-05-11

* Delete update-changelog.yml by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/525
* Add error handling tests for VoyageAI reranking by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/527
* Add error handling tests for OpenAI image generation by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/528
* Add error handling tests for VoyageAI embeddings by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/526
* Handle Anthropic pause_turn server-tool continuations by [@CodeWrap](https://github.com/CodeWrap) in https://github.com/laravel/ai/pull/493
* Add sub-agent support as tools by [@JVillator0](https://github.com/JVillator0) in https://github.com/laravel/ai/pull/348
* Make conversation/message table names configurable by [@timmcleod](https://github.com/timmcleod) in https://github.com/laravel/ai/pull/484
* Add error handling tests for image generation (Gemini, AzureOpenAI, OpenRouter) by [@mdalikadar](https://github.com/mdalikadar) in https://github.com/laravel/ai/pull/545
* Add rate limit and overloaded error tests for ElevenLabs audio by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/542
* Add rate limit and overloaded error tests for Cohere reranking by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/540
* Add rate limit and overloaded error tests for Jina reranking by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/541
* Add tests for Gemini image generation safety blocks by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/547
* Add error handling tests for embeddings (OpenAI, Gemini) by [@mdalikadar](https://github.com/mdalikadar) in https://github.com/laravel/ai/pull/546
* Fix parameter name in GeneratesEmbeddings PHPDoc by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/549
* Remove stale @param and unused Request import in Vercel protocol trait by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/551
* Fix nonexistent ImageAttachment type in image-related PHPDoc by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/550
* Add error handling tests for AzureOpenAI image generation by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/537
* Mark nullable size and quality docblocks across image gateways by [@mosabbirrakib](https://github.com/mosabbirrakib) in https://github.com/laravel/ai/pull/552
* Broadcast stream_failed event when BroadcastAgent job fails by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/536
* Gemini context cache support via cachedContent param in agent provider options by [@dumbbellcode](https://github.com/dumbbellcode) in https://github.com/laravel/ai/pull/556
* Fix: DeepSeek 400 Bad Request on multi-turn tool-calls by preserving `reasoning_content` by [@k1rana](https://github.com/k1rana) in https://github.com/laravel/ai/pull/534
* OpenRouter TTS and STT support by [@ondrejehrlich](https://github.com/ondrejehrlich) in https://github.com/laravel/ai/pull/559
* Support provider options in embeddings by [@dumbbellcode](https://github.com/dumbbellcode) in https://github.com/laravel/ai/pull/555
* Enable failover during stream iteration by [@kachelle](https://github.com/kachelle) in https://github.com/laravel/ai/pull/279

## [v0.6.7](https://github.com/laravel/ai/compare/v0.6.6...v0.6.7) - 2026-05-07

### What's Changed

* Add coding standards workflow by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/487
* Bind AiManager as singleton to preserve driver extensions across jobs by [@ejtmicroventures](https://github.com/ejtmicroventures) in https://github.com/laravel/ai/pull/411
* fix(anthropic): preserve provider content blocks on assistant replay (refs #298) by [@CodeWrap](https://github.com/CodeWrap) in https://github.com/laravel/ai/pull/392
* Drop redundant tool_config from Gemini text requests by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/490
* Update AssistantMessage.php by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/491
* Add GitHub community health files and workflows by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/488
* Add error handling tests for Mistral embeddings by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/495
* Add error handling tests for Ollama embeddings by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/496
* Add diarize and error handling tests for Mistral transcription by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/494
* Add error handling tests for Azure OpenAI embeddings by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/497
* Add error handling tests for OpenAI transcription by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/501
* Add error handling tests for OpenRouter embeddings by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/498
* Add error handling tests for xAI image generation by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/502
* Add toArray and jsonSerialize to StructuredStep by [@plusemon](https://github.com/plusemon) in https://github.com/laravel/ai/pull/504
* Bedrock : support Base64 image for BedrockTextGateway by [@DenneulinThomas](https://github.com/DenneulinThomas) in https://github.com/laravel/ai/pull/500
* \[0.x\] Add image generation support to AzureOpenAiProvider by [@maherelgamil](https://github.com/maherelgamil) in https://github.com/laravel/ai/pull/505
* Fix OpenAI citation deduplication by URL by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/509
* Remove URL overrides from providers that rarely need them by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/492
* Preserve OpenAI url citation span indices and stop deduping by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/510
* Add Gemini TTS and STT support by [@allurco](https://github.com/allurco) in https://github.com/laravel/ai/pull/81
* Allow configuring the database connection for DatabaseConversationStore by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/469
* Align xAI URL citations with OpenAI response parsing by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/513
* Add missing type declaration to ToolResult $result property by [@mahfuz-rahman007](https://github.com/mahfuz-rahman007) in https://github.com/laravel/ai/pull/518
* Test Anthropic streaming tool_use finish reason without tool blocks by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/515
* Add missing type hint to $quality parameter in defaultImageOptions by [@mahfuz-rahman007](https://github.com/mahfuz-rahman007) in https://github.com/laravel/ai/pull/516
* Add missing parameter name in EmbeddingsResponse PHPDoc by [@mahfuz-rahman007](https://github.com/mahfuz-rahman007) in https://github.com/laravel/ai/pull/517
* Add config option to disable LLM-generated conversation titles by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/474
* Sync conversation metadata after streamed responses by [@dhrupo](https://github.com/dhrupo) in https://github.com/laravel/ai/pull/434
* Expand streaming finish-reason parity coverage across providers by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/521
* Expand OpenAI-family streaming finish reason parity tests by [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) in https://github.com/laravel/ai/pull/523

### New Contributors

* [@ejtmicroventures](https://github.com/ejtmicroventures) made their first contribution in https://github.com/laravel/ai/pull/411
* [@plusemon](https://github.com/plusemon) made their first contribution in https://github.com/laravel/ai/pull/504
* [@DenneulinThomas](https://github.com/DenneulinThomas) made their first contribution in https://github.com/laravel/ai/pull/500
* [@Anoop-Kadachi](https://github.com/Anoop-Kadachi) made their first contribution in https://github.com/laravel/ai/pull/509
* [@allurco](https://github.com/allurco) made their first contribution in https://github.com/laravel/ai/pull/81
* [@mahfuz-rahman007](https://github.com/mahfuz-rahman007) made their first contribution in https://github.com/laravel/ai/pull/518
* [@dhrupo](https://github.com/dhrupo) made their first contribution in https://github.com/laravel/ai/pull/434

**Full Changelog**: https://github.com/laravel/ai/compare/v0.6.6...v0.6.7

## [v0.6.6](https://github.com/laravel/ai/compare/v0.6.5...v0.6.6) - 2026-05-02

### What's Changed

* Add transcription feature tests for OpenAI provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/468
* Add audio feature tests for OpenAI provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/471
* Fix reasoning data lost when restoring conversation history by [@Cbrad24](https://github.com/Cbrad24) in https://github.com/laravel/ai/pull/301
* Add top_p configuration option for text generation requests by [@Duetro](https://github.com/Duetro) in https://github.com/laravel/ai/pull/306
* Allow tools to declare their name dynamically by [@seankndy](https://github.com/seankndy) in https://github.com/laravel/ai/pull/420
* feat: enhance assistant message mapping and extend tool call attributes by [@mohali-id](https://github.com/mohali-id) in https://github.com/laravel/ai/pull/461
* Pass through provider specific Gemini image aspect ratios by [@morcken](https://github.com/morcken) in https://github.com/laravel/ai/pull/282
* Add image generation support to OpenRouterProvider by [@billyfranklim1](https://github.com/billyfranklim1) in https://github.com/laravel/ai/pull/333
* Throw helpful error when ai.default config is an array by [@JoshSalway](https://github.com/JoshSalway) in https://github.com/laravel/ai/pull/327
* \[0.x\] Fix conversational message iterable handling in text generation by [@Button99](https://github.com/Button99) in https://github.com/laravel/ai/pull/345
* Surface usage tokens in OpenAI and Gemini image responses by [@maherelgamil](https://github.com/maherelgamil) in https://github.com/laravel/ai/pull/482
* Reindex tool calls and results before persisting to prevent JSON object encoding by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/473

### New Contributors

* [@Cbrad24](https://github.com/Cbrad24) made their first contribution in https://github.com/laravel/ai/pull/301
* [@Duetro](https://github.com/Duetro) made their first contribution in https://github.com/laravel/ai/pull/306
* [@seankndy](https://github.com/seankndy) made their first contribution in https://github.com/laravel/ai/pull/420
* [@mohali-id](https://github.com/mohali-id) made their first contribution in https://github.com/laravel/ai/pull/461
* [@morcken](https://github.com/morcken) made their first contribution in https://github.com/laravel/ai/pull/282
* [@billyfranklim1](https://github.com/billyfranklim1) made their first contribution in https://github.com/laravel/ai/pull/333
* [@JoshSalway](https://github.com/JoshSalway) made their first contribution in https://github.com/laravel/ai/pull/327

**Full Changelog**: https://github.com/laravel/ai/compare/v0.6.5...v0.6.6

## [v0.6.5](https://github.com/laravel/ai/compare/v0.6.4...v0.6.5) - 2026-04-29

### What's Changed

* fix(bedrock): bedrock converse API parameter edge cases by [@dumbbellcode](https://github.com/dumbbellcode) in https://github.com/laravel/ai/pull/463
* fix(bedrock): incorrect name format in user attachments for bedrock provider by [@dumbbellcode](https://github.com/dumbbellcode) in https://github.com/laravel/ai/pull/465
* fix(bedrock): silent tool call failures by [@dumbbellcode](https://github.com/dumbbellcode) in https://github.com/laravel/ai/pull/464
* Support configurable base URL for Jina provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/470
* Support configurable base URL for ElevenLabs provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/472
* Add embedding feature tests for OpenAI provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/467
* fix(openai, anthropic): cast empty tool args to object by [@CodeWrap](https://github.com/CodeWrap) in https://github.com/laravel/ai/pull/419

**Full Changelog**: https://github.com/laravel/ai/compare/v0.6.4...v0.6.5

## [v0.6.4](https://github.com/laravel/ai/compare/v0.6.3...v0.6.4) - 2026-04-28

### What's Changed

* Add tool mapping test suite for DeepSeek provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/440
* Add provider options test suite for DeepSeek provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/439
* Add message mapping test suite for DeepSeek provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/438
* Fix duplicate helper function causing fatal test bootstrap error by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/443
* use getter functions in toArray method of file classes by [@GigaGiorgadze](https://github.com/GigaGiorgadze) in https://github.com/laravel/ai/pull/436
* fix: detect LocalImage MIME type across native gateways by [@maherelgamil](https://github.com/maherelgamil) in https://github.com/laravel/ai/pull/430
* fix: only send explicitly set image options in OpenAI provider by [@navneetkumar-pim-webkul](https://github.com/navneetkumar-pim-webkul) in https://github.com/laravel/ai/pull/415
* Add toAudio macro to Stringable by [@nhedger](https://github.com/nhedger) in https://github.com/laravel/ai/pull/264
* Adding agent methods for text generation options by [@MaestroError](https://github.com/MaestroError) in https://github.com/laravel/ai/pull/198
* Add configurable URL support and base URL tests for Cohere provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/452
* Add error handling feature tests for ElevenLabs, Cohere, Jina, and VoyageAi by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/448
* Add image generation feature tests for xAI provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/447
* Add embedding feature tests for Gemini provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/450
* Add base URL feature tests for VoyageAi provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/451
* Align Bedrock image and error handling with AWS API by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/442
* Add image generation feature tests for Gemini provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/449
* fix(bedrock): bedrock text gateway response messages and steps by [@dumbbellcode](https://github.com/dumbbellcode) in https://github.com/laravel/ai/pull/458
* fix(bedrock): correct default model IDs by [@catatsumuri](https://github.com/catatsumuri) in https://github.com/laravel/ai/pull/460

### New Contributors

* [@GigaGiorgadze](https://github.com/GigaGiorgadze) made their first contribution in https://github.com/laravel/ai/pull/436
* [@navneetkumar-pim-webkul](https://github.com/navneetkumar-pim-webkul) made their first contribution in https://github.com/laravel/ai/pull/415
* [@MaestroError](https://github.com/MaestroError) made their first contribution in https://github.com/laravel/ai/pull/198
* [@dumbbellcode](https://github.com/dumbbellcode) made their first contribution in https://github.com/laravel/ai/pull/458
* [@catatsumuri](https://github.com/catatsumuri) made their first contribution in https://github.com/laravel/ai/pull/460

**Full Changelog**: https://github.com/laravel/ai/compare/v0.6.3...v0.6.4

## [v0.6.3](https://github.com/laravel/ai/compare/v0.6.2...v0.6.3) - 2026-04-22

* fix(gateway): fix DeepSeek usage stats by [@aaronlei](https://github.com/aaronlei) in https://github.com/laravel/ai/pull/435
* Add agent fake test suite for DeepSeek provider by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/437
* Bedrock provider by [@tott](https://github.com/tott) in https://github.com/laravel/ai/pull/270

## [v0.6.2](https://github.com/laravel/ai/compare/v0.6.1...v0.6.2) - 2026-04-21

**Full Changelog**: https://github.com/laravel/ai/compare/v0.6.1...v0.6.2

## [v0.6.1](https://github.com/laravel/ai/compare/v0.6.0...v0.6.1) - 2026-04-21

* Add HandlesFailoverErrors to VoyageAiGateway by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/424
* Add HandlesFailoverErrors to CohereGateway and JinaGateway by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/423
* Add test suite for CohereProvider (embeddings and reranking) by [@maherelgamil](https://github.com/maherelgamil) in https://github.com/laravel/ai/pull/425
* Add test suite for ElevenLabsProvider (audio and transcription) by [@maherelgamil](https://github.com/maherelgamil) in https://github.com/laravel/ai/pull/426
* Memoize ElevenLabs gateway instances by [@maherelgamil](https://github.com/maherelgamil) in https://github.com/laravel/ai/pull/427
* Add test suite for JinaProvider (embeddings and reranking) by [@maherelgamil](https://github.com/maherelgamil) in https://github.com/laravel/ai/pull/418
* Remove redundant match expressions in ElevenLabsGateway by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/422
* Apply Files::put(name:) override to StorableFile inputs by [@maherelgamil](https://github.com/maherelgamil) in https://github.com/laravel/ai/pull/428
* Remove unused prism-php/prism dependency by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/414
* \[0.x\] Add timeout parameter to Agent contract by [@Tiagospem](https://github.com/Tiagospem) in https://github.com/laravel/ai/pull/412

## [v0.6.0](https://github.com/laravel/ai/compare/v0.5.1...v0.6.0) - 2026-04-16

### What's Changed

* fix(anthropic): cast server_tool_use.input to object by [@CodeWrap](https://github.com/CodeWrap) in https://github.com/laravel/ai/pull/389
* Fix Mistral transcription with diarize() by [@NoelDeMartin](https://github.com/NoelDeMartin) in https://github.com/laravel/ai/pull/385
* \[0.x\] Add feature tests into CI by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/384
* Update StoreTest.php by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/394
* Handle nullable tool parameter types for Gemini gateway by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/386
* Fix HasStructuredOutput agents crashing with empty schema by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/391
* Move test fixture classes and files into tests/Fixtures/ by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/397
* \[0.x\] Fix actions deprecation warnings by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/401
* Add OpenRouter gateway for direct API integration by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/395
* Migrate VoyageAi off Prism to native HTTP gateway by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/398
* Add Ollama gateway for direct API integration by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/396
* Migrate DeepSeek provider to a native gateway by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/399
* Add correct finish reason to Gemini streaming text responses by [@dash8x](https://github.com/dash8x) in https://github.com/laravel/ai/pull/403
* Refine document attachment mapping and parameterize agent tests by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/408
* \[0.x\] Fix HasTools::tools() return type to accept ProviderTool by [@sumaiazaman](https://github.com/sumaiazaman) in https://github.com/laravel/ai/pull/353
* Fix structured output and tool-call handling in native gateways by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/409
* Migrate AzureOpenAiProvider from Prism to dedicated gateway by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/404
* Update Anthropic smartest model default to Claude Opus 4.7 by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/413

### New Contributors

* [@CodeWrap](https://github.com/CodeWrap) made their first contribution in https://github.com/laravel/ai/pull/389
* [@dash8x](https://github.com/dash8x) made their first contribution in https://github.com/laravel/ai/pull/403
* [@sumaiazaman](https://github.com/sumaiazaman) made their first contribution in https://github.com/laravel/ai/pull/353

**Full Changelog**: https://github.com/laravel/ai/compare/v0.5.1...v0.6.0

## [v0.5.1](https://github.com/laravel/ai/compare/v0.5.0...v0.5.1) - 2026-04-10

### What's Changed

* Handle provider overload errors in native gateways for failover by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/378
* Fix MistralProvider ignoring injected fake gateways by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/375
* Migrate test suite from PHPUnit to Pest PHP by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/366
* Move Gemini file and store gateways into Gemini namespace by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/382

**Full Changelog**: https://github.com/laravel/ai/compare/v0.5.0...v0.5.1

## [v0.5.0](https://github.com/laravel/ai/compare/v0.4.5...v0.5.0) - 2026-04-09

* Fix Mistral default transcription model by [@NoelDeMartin](https://github.com/NoelDeMartin) in https://github.com/laravel/ai/pull/325
* Update prism-php/prism dependency version by [@rspahni](https://github.com/rspahni) in https://github.com/laravel/ai/pull/322
* Switch Gemini structured output to response_json_schema by [@ipalaus](https://github.com/ipalaus) in https://github.com/laravel/ai/pull/364
* Preserve configured options in tool loop follow-up requests by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/363
* Add Mistral gateway for direct API integration by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/368
* Add xAI gateway for Responses API by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/310
* Add missing gateway tests for Groq and OpenAI providers by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/370

## [v0.4.5](https://github.com/laravel/ai/compare/v0.4.4...v0.4.5) - 2026-04-08

* Fix ProviderDocument OpenAI attachment mapping by [@qwertyquest](https://github.com/qwertyquest) in https://github.com/laravel/ai/pull/360
* Add Gemini gateway for direct API integration by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/312

## [v0.4.4](https://github.com/laravel/ai/compare/v0.4.3...v0.4.4) - 2026-04-06

* Add Groq gateway for Chat Completions API by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/311
* Add direct Anthropic gateway for Messages API by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/309
* Fix OpenAI strict tool parameters and persist providerOptions in tool loops by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/340
* Fix missing additionalProperties on nested objects in strict schemas by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/357

## [v0.4.3](https://github.com/laravel/ai/compare/v0.4.2...v0.4.3) - 2026-04-01

* Apply missing providerOptions and align maxSteps in OpenAI gateway by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/338
* Add missing filename to OpenAI input_file attachment mappings by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/324

## [v0.4.2](https://github.com/laravel/ai/compare/v0.4.1...v0.4.2) - 2026-03-27

* fix: use correct file extension for audio transcription uploads by [@radumetes](https://github.com/radumetes) in https://github.com/laravel/ai/pull/316
* \[0.x\] Fix type error in fileMatchingCallback when fileId is null by [@Button99](https://github.com/Button99) in https://github.com/laravel/ai/pull/295

## [v0.4.1](https://github.com/laravel/ai/compare/v0.4.0...v0.4.1) - 2026-03-26

* Respect configured OpenAI base URL and fixes #314 by [@AnnoyingTechnology](https://github.com/AnnoyingTechnology) in https://github.com/laravel/ai/pull/315

## [v0.4.0](https://github.com/laravel/ai/compare/v0.3.2...v0.4.0) - 2026-03-25

* Add OpenAI gateway for Responses API by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/275
* Update skill Content by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/287

## [v0.3.2](https://github.com/laravel/ai/compare/v0.3.1...v0.3.2) - 2026-03-18

**Full Changelog**: https://github.com/laravel/ai/compare/v0.3.1...v0.3.2

## [v0.3.1](https://github.com/laravel/ai/compare/v0.3.0...v0.3.1) - 2026-03-17

* Update default OpenRouter text models to Anthropics 4.6 versions by [@fosron](https://github.com/fosron) in https://github.com/laravel/ai/pull/268
* \[0.x\] Remove redundant Collection wrapping in StreamEnd::combineUsage(). by [@Button99](https://github.com/Button99) in https://github.com/laravel/ai/pull/272
* Add configurable timeout for audio requests by [@nhedger](https://github.com/nhedger) in https://github.com/laravel/ai/pull/263
* \[0.x\] Fix file_get_contents() return value not handled if the file does not exist in Local file classes by [@Button99](https://github.com/Button99) in https://github.com/laravel/ai/pull/267

## [v0.3.0](https://github.com/laravel/ai/compare/v0.2.8...v0.3.0) - 2026-03-12

* \[0.x\] Adjust AddsToolsToPrismRequestsTest by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/256
* Add configurable timeout for embedding requests by [@nhedger](https://github.com/nhedger) in https://github.com/laravel/ai/pull/262
* Fix conversation leakage in RemembersConversations::forUser() by [@Button99](https://github.com/Button99) in https://github.com/laravel/ai/pull/260
* \[0.x\] Create a CI test workflow by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/258
* \[0.x\] rename anonymous class helper methods to avoid Pint renaming by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/257
* Add failover support for insufficient credits and quota errors by [@meirdick](https://github.com/meirdick) in https://github.com/laravel/ai/pull/249
* Fix missing audio file types in PrismMessages attachment conversion by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/247
* Add embedding support for OpenRouter provider by [@remcom](https://github.com/remcom) in https://github.com/laravel/ai/pull/237
* Fix ErrorEvent property access in PrismStreamEvent by [@Husseinadq](https://github.com/Husseinadq) in https://github.com/laravel/ai/pull/217
* fix: structured output schema definition by [@ralphjsmit](https://github.com/ralphjsmit) in https://github.com/laravel/ai/pull/252
* Add Ollama dimensions option to embeddings by [@WoutervdBrink](https://github.com/WoutervdBrink) in https://github.com/laravel/ai/pull/190
* Fix tool call history not round-tripped in conversation context by [@nicodevs](https://github.com/nicodevs) in https://github.com/laravel/ai/pull/203
* \[0.x\] Add support for configuring provider options on agents by [@shafimsp](https://github.com/shafimsp) in https://github.com/laravel/ai/pull/166

## [v0.2.8](https://github.com/laravel/ai/compare/v0.2.7...v0.2.8) - 2026-03-10

* \[0.x\] Makes imports consistent by [@nunomaduro](https://github.com/nunomaduro) in https://github.com/laravel/ai/pull/253

## [v0.2.7](https://github.com/laravel/ai/compare/v0.2.6...v0.2.7) - 2026-03-10

* refactor: add `Lab` enum as a type to the `$provider` parameter in agent methods in Agent contract. by [@delabon](https://github.com/delabon) in https://github.com/laravel/ai/pull/245
* refactor: remove the `$options` parameter from `addProviderTools` method calls by [@delabon](https://github.com/delabon) in https://github.com/laravel/ai/pull/244
* Fix StreamableAgentResponse signature to accept conversation user by [@Button99](https://github.com/Button99) in https://github.com/laravel/ai/pull/246
* fix: pass outputDimension for VoyageAI embeddings by [@markritterman](https://github.com/markritterman) in https://github.com/laravel/ai/pull/243
* Fix BroadcastAgent passing wrong response type to then() callbacks by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/248

## [v0.2.6](https://github.com/laravel/ai/compare/v0.2.5...v0.2.6) - 2026-03-04

* Rename Skill by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/227
* \[0.x\] Allow for arrays and enum for providers in the macros by [@josephkerkhof](https://github.com/josephkerkhof) in https://github.com/laravel/ai/pull/242
* \[0.x\] Add Message import and @return docblock to agent stubs by [@josephkerkhof](https://github.com/josephkerkhof) in https://github.com/laravel/ai/pull/240
* Renamed image to image_size in geminiprovider according to gemini api by [@Jeroen-chu](https://github.com/Jeroen-chu) in https://github.com/laravel/ai/pull/235
* \[0.x\] Fix middleware stub naming conflict by [@mt-shihab26](https://github.com/mt-shihab26) in https://github.com/laravel/ai/pull/234
* Improve base URL logic to prevent double path segments by [@Danni2901](https://github.com/Danni2901) in https://github.com/laravel/ai/pull/226
* Fix undefined variable $e in withModelFailover when providers array is empty by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/221
* Fix undefined variable $e in PendingResponse failover loops by [@sulimanbenhalim](https://github.com/sulimanbenhalim) in https://github.com/laravel/ai/pull/225

## [v0.2.5](https://github.com/laravel/ai/compare/v0.2.4...v0.2.5) - 2026-02-26

* Revert "Fix streaming generators under Octane" by [@taylorotwell](https://github.com/taylorotwell) in https://github.com/laravel/ai/pull/220

## [v0.2.4](https://github.com/laravel/ai/compare/v0.2.3...v0.2.4) - 2026-02-26

* \[0.x\] Fix missing Base64Document import in Store. by [@Button99](https://github.com/Button99) in https://github.com/laravel/ai/pull/207
* Chore: Fix Pint issues by [@delabon](https://github.com/delabon) in https://github.com/laravel/ai/pull/196
* Fix ReasoningDelta Vercel serialization to match Prism delta events by [@christopherarter](https://github.com/christopherarter) in https://github.com/laravel/ai/pull/202

## [v0.2.3](https://github.com/laravel/ai/compare/v0.2.2...v0.2.3) - 2026-02-26

* Add PHP 8.3 support by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/212

## [v0.2.2](https://github.com/laravel/ai/compare/v0.2.1...v0.2.2) - 2026-02-25

* Add PHP 8.3 support by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/212

## [v0.2.1](https://github.com/laravel/ai/compare/v0.2.0...v0.2.1) - 2026-02-19

* Make provider default models configurable via ai config by [@pfrug](https://github.com/pfrug) in https://github.com/laravel/ai/pull/183
* Fix typo in comment for tool calls storagefix: correct typo in CanStr… by [@wuwx](https://github.com/wuwx) in https://github.com/laravel/ai/pull/181
* Add support for timeouts in transcription by [@NietThijmen](https://github.com/NietThijmen) in https://github.com/laravel/ai/pull/176
* \[0.x\] Add make:agent-middleware command by [@mt-shihab26](https://github.com/mt-shihab26) in https://github.com/laravel/ai/pull/177
* \[0.x\] Allow nullable user IDs in conversation tables by [@Button99](https://github.com/Button99) in https://github.com/laravel/ai/pull/175
* Update parameter name in EmbeddingProvider contract for consistency by [@josephkerkhof](https://github.com/josephkerkhof) in https://github.com/laravel/ai/pull/168
* \[0.x\] Add return type annotations to interfaces by [@josephkerkhof](https://github.com/josephkerkhof) in https://github.com/laravel/ai/pull/167
* Allow Lab enum for Provider attribute by [@olavocneto](https://github.com/olavocneto) in https://github.com/laravel/ai/pull/169
* Fix missing exception handling by [@mubbi](https://github.com/mubbi) in https://github.com/laravel/ai/pull/161
* chore: document thrown exceptions by [@mubbi](https://github.com/mubbi) in https://github.com/laravel/ai/pull/160
* Fix invalid Message role and null response in HandlesRateLimiting by [@monayemislam](https://github.com/monayemislam) in https://github.com/laravel/ai/pull/150
* chore: add return/parameter types by [@mubbi](https://github.com/mubbi) in https://github.com/laravel/ai/pull/157
* \[0.x\] Ensure StreamEvent broadcast doesn't double prefix private channels by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/148

## [v0.2.0](https://github.com/laravel/ai/compare/v0.1.5...v0.2.0) - 2026-02-18

**Full Changelog**: https://github.com/laravel/ai/compare/v0.1.5...v0.2.0

## [v0.1.5](https://github.com/laravel/ai/compare/v0.1.4...v0.1.5) - 2026-02-12

**Full Changelog**: https://github.com/laravel/ai/compare/v0.1.4...v0.1.5

## [v0.1.4](https://github.com/laravel/ai/compare/v0.1.3...v0.1.4) - 2026-02-12

* \[0.x\] Fix ThinkingComplete stream event passing undefined $delta property by [@jkbennemann](https://github.com/jkbennemann) in https://github.com/laravel/ai/pull/88
* Add missing chunking_strategy provider option for diarized transcriptions by [@kachelle](https://github.com/kachelle) in https://github.com/laravel/ai/pull/87
* Return $this when calling location method in WebSearch by [@lcorbett89](https://github.com/lcorbett89) in https://github.com/laravel/ai/pull/84
* \[0.x\] Sort arguments by [@lucasmichot](https://github.com/lucasmichot) in https://github.com/laravel/ai/pull/74
* \[0x\] Use new `Collection` and new `Stringable` by [@lucasmichot](https://github.com/lucasmichot) in https://github.com/laravel/ai/pull/73
* \[0.x\] Use `contains` and `doesntCountain` for all assertions by [@lucasmichot](https://github.com/lucasmichot) in https://github.com/laravel/ai/pull/70
* \[0.x\] Prefer `::class` notation by [@lucasmichot](https://github.com/lucasmichot) in https://github.com/laravel/ai/pull/69
* Support user string IDs by [@bensherred](https://github.com/bensherred) in https://github.com/laravel/ai/pull/66
* \[0.x\] Normalize `composer.json` by [@lucasmichot](https://github.com/lucasmichot) in https://github.com/laravel/ai/pull/68
* Add support for anonymous users by [@bensherred](https://github.com/bensherred) in https://github.com/laravel/ai/pull/122
* chore(config): remove unused import from config by [@monurakkaya](https://github.com/monurakkaya) in https://github.com/laravel/ai/pull/116
* fix: fall back to raw arguments when schema_definition key is missing by [@MaximeWillinger](https://github.com/MaximeWillinger) in https://github.com/laravel/ai/pull/115
* fix: handle nullable usage in stream end events by [@MaximeWillinger](https://github.com/MaximeWillinger) in https://github.com/laravel/ai/pull/114
* Add API key to provider configuration in image and audio generation by [@Claudio-Emmolo](https://github.com/Claudio-Emmolo) in https://github.com/laravel/ai/pull/110
* Fix fromUpload() ignoring $mime parameter by [@mubbi](https://github.com/mubbi) in https://github.com/laravel/ai/pull/108
* Fix PrismException::toAiException() crash by [@mubbi](https://github.com/mubbi) in https://github.com/laravel/ai/pull/106
* Adds missing Tool import to stubs by [@florianraith](https://github.com/florianraith) in https://github.com/laravel/ai/pull/103
* \[0.x\] Prefer specific PHPUnit assertions by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/96
* \[0.x\] Forward dimensions to Prism embedding requests by [@alaminfirdows](https://github.com/alaminfirdows) in https://github.com/laravel/ai/pull/97
* \[0.0.x\] Add array return type to `toArray` by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/95
* Fix AgentPrompted event null prompt when middleware short-circuits by [@SanderMuller](https://github.com/SanderMuller) in https://github.com/laravel/ai/pull/100
* \[0.x\] Adjust assertEquals order by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/94
* Fix streaming generators under Octane by [@csfh](https://github.com/csfh) in https://github.com/laravel/ai/pull/118
* Add Reranking to Voyage AI by [@eznix86](https://github.com/eznix86) in https://github.com/laravel/ai/pull/63
* Add string representation to Provider to prevent fatal error in unsupported provider path by [@boynet](https://github.com/boynet) in https://github.com/laravel/ai/pull/142
* fix: add missing arguments fallback in PrismTool object code paths by [@anilcancakir](https://github.com/anilcancakir) in https://github.com/laravel/ai/pull/140
* Fix docblock for transcribe() in GeneratesTranscriptions by [@monayemislam](https://github.com/monayemislam) in https://github.com/laravel/ai/pull/136
* Fix typos in AiManager DocBlocks by [@jasim-k](https://github.com/jasim-k) in https://github.com/laravel/ai/pull/129
* Fix undefined array key error in queued agent assertions by [@mubbi](https://github.com/mubbi) in https://github.com/laravel/ai/pull/126
* Chore: Add unit test suite to phpunit.xml.dist by [@delabon](https://github.com/delabon) in https://github.com/laravel/ai/pull/124
* Add Azure OpenAI support by [@imYashGupta](https://github.com/imYashGupta) in https://github.com/laravel/ai/pull/60
* Allow stream provider failover by [@Button99](https://github.com/Button99) in https://github.com/laravel/ai/pull/135
* Add `AiProvider` enum for provider identifiers by [@pushpak1300](https://github.com/pushpak1300) in https://github.com/laravel/ai/pull/24
* feat: add custom base URL support for AI providers by [@sadhakbj](https://github.com/sadhakbj) in https://github.com/laravel/ai/pull/52

## [v0.1.3](https://github.com/laravel/ai/compare/v0.1.2...v0.1.3) - 2026-02-06

* Feature/deepseek integration by [@ihxnnxs](https://github.com/ihxnnxs) in https://github.com/laravel/ai/pull/29
* \[0.x\] Update .gitignore by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/43
* Fix ToolCall arguments passed as JSON string instead of array by [@nickgerrer](https://github.com/nickgerrer) in https://github.com/laravel/ai/pull/37
* Fix/typos param order by [@CaReS0107](https://github.com/CaReS0107) in https://github.com/laravel/ai/pull/35
* Allow passing connection config parameters in provider configuration (#32) by [@ihxnnxs](https://github.com/ihxnnxs) in https://github.com/laravel/ai/pull/34
* Add Model attribute by [@dwightwatson](https://github.com/dwightwatson) in https://github.com/laravel/ai/pull/57
* Support dynamic tool names via method_exists fallback by [@gracjankubicki](https://github.com/gracjankubicki) in https://github.com/laravel/ai/pull/56
* \[0.x\] Add VoyageAI driver by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/47
* \[0.x\] Add Mistral AI support by [@jackbayliss](https://github.com/jackbayliss) in https://github.com/laravel/ai/pull/40

## [v0.1.2](https://github.com/laravel/ai/compare/v0.1.1...v0.1.2) - 2026-02-05

**Full Changelog**: https://github.com/laravel/ai/compare/v0.1.1...v0.1.2

## [v0.1.1](https://github.com/laravel/ai/compare/v0.1.0...v0.1.1) - 2026-02-05

* \[0.x\] use `array_any` by [@lucasmichot](https://github.com/lucasmichot) in https://github.com/laravel/ai/pull/28
* Rename index for agent conversations table by [@leek](https://github.com/leek) in https://github.com/laravel/ai/pull/27
