# copybara.publisher on GitHub

1C-Bitrix module for **Copybara** (Копибара, [copybara.ai](https://copybara.ai)).

Copybara prepares the material. The module receives JSON on `/api/copybara/v1`, checks HMAC and the published allow-list, then writes a draft or a published iblock element. Sending the same material again updates that element.

## GitHub About

Copybara module for 1C-Bitrix: HMAC JSON API that publishes materials from copybara.ai into an iblock.

## Коротко

Модуль Copybara для 1С-Битрикс. Копибара на copybara.ai готовит текст и обложку, модуль записывает черновик или публикацию в инфоблок и при повторной отправке обновляет тот же элемент.

## Marketplace draft (not submitted)

Name: Copybara Publisher  
Code: copybara.publisher  
Short: Publish Copybara materials into a 1C-Bitrix iblock.  
Description: Copybara on copybara.ai collects sources and writes the text. The module installs into `/local/modules`, opens `/api/copybara/v1`, checks Bearer + HMAC + the copybara.ai allow-list, and creates or updates an iblock element. Marketplace catalog is not part of this release.
