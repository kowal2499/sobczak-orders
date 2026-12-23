# Statusy AgreementLine - polityka przejść

Status: szkic do akceptacji. Rozdział 2 opisuje stan faktyczny (grudzień 2026), rozdziały 3-8
docelowy kształt. Pytania do rozstrzygnięcia są zebrane w rozdziale 9.

## 1. Cel

Zebrać rozproszoną logikę statusów linii zamówienia w jednym miejscu po stronie serwera, tak żeby:

- backend był jedynym arbitrem, które przejście jest dozwolone (dziś przyjmuje dowolną liczbę),
- front nie liczył reguł sam, tylko pokazywał akcje, które zwróci serwer,
- reguły dało się pokryć testami jednostkowymi bez bazy,
- każda zmiana statusu zostawiała wpis w dzienniku zdarzeń.

Poza zakresem: statusy zadań produkcyjnych (`Production`, 0-4), statusy `Task`, status `Agreement`.

## 2. Stan faktyczny

### 2.1 Statusy

| wartość | stała | etykieta | jak się tu trafia |
|---|---|---|---|
| 5 | `STATUS_WAITING` | Oczekujące | utworzenie linii; przywrócenie z kosza linii bez produkcji |
| 10 | `STATUS_MANUFACTURING` | W realizacji | `POST /production/start/{id}`; przywrócenie z kosza linii z produkcją |
| 15 | `STATUS_WAREHOUSE` | Magazyn | akcja ręczna |
| 20 | `STATUS_ARCHIVED` | Archiwum | akcja ręczna |
| 25 | `STATUS_DELETED` | Kosz | akcja ręczna |

Stałe są zdefiniowane w czterech miejscach: `src/Entity/AgreementLine.php`,
`assets/js-vue/src/definitions/agreementLineStatuses.js`, `modules/app/navigation/menu.js`,
`components/navigation/NavOrders.vue`.

### 2.2 Gdzie zmienia się status

| ścieżka | co robi | walidacja |
|---|---|---|
| `CreateAgreementCommandHandler`, `UpdateAgreementCommandHandler` (nowa linia) | ustawia 5 | - |
| `POST /production/start/{id}` (`ProductionController::startProduction`) | zamienia duchy na produkcje, ustawia 10, loguje `production_started` | odrzuca tylko, gdy istnieje produkcja niebędąca duchem; statusu linii nie sprawdza |
| `POST /agreement_line/archive/{id}/{statusId}` (`AgreementLineController::setStatus`) | ustawia **dowolną** liczbę, loguje według `AgreementActivityLogType::forStatus()` | brak |
| `POST /production/delete/{id}` | ustawia 5, usuwa produkcje | brak; z frontu nieużywany (`api/production.js::delete` nie ma wywołań) |
| `PUT /agreement_line/update/{id}` | przywraca stary status po przetworzeniu formularza | `AgreementLineType` ma pole `status`, ale jest ignorowane |

### 2.3 Reguły, które dziś istnieją tylko na froncie

Komponenty `components/common/LineActions.vue` (lista zamówień, encja) i
`modules/agreementLineRM/components/LineActions2.vue` (lista produkcji, read model) są prawie
kopiami. Warunki:

- **Magazyn**: ma produkcję, `CAN_PRODUCTION`, status != 15, produkcja zakończona.
- **Archiwum**: ma produkcję, `CAN_PRODUCTION`, status != 20, produkcja zakończona.
- **Kosz**: zawsze widoczne (computed `canTrash` istnieje, ale nie jest użyty).
- **Przywróć** (tylko w koszu): 10, gdy linia ma produkcję, inaczej 5.
- **Usuń trwale** (tylko w koszu): `CAN_ORDERS_DELETE`.
- **Zleć produkcję**: brak produkcji i `CAN_PRODUCTION`.

Różnica między kopiami: `LineActions` liczy `hasProduction` bez duchów, `LineActions2` z duchami.
Na liście produkcji to nie szkodzi, bo pokazuje ona tylko linie z produkcją niebędącą duchem.

"Produkcja zakończona" to niepuste `AgreementLine::productionCompletionDate` (w read modelu
`productionEndDate`), liczone przez `ProductionCompletionDateResolverService`: wszystkie produkcje
linii (z INTOREX) mają status 3 lub 4, co najmniej jedna ma 3 i istnieje jej log zmiany na 3.
Linia z samymi "nie dotyczy" nigdy nie jest zakończona.

### 2.4 Skutki braku reguł

- Można przejść 20 -> 15, 10 -> 20 z pominięciem magazynu, 5 -> 25.
- Status nie cofa się, gdy dział wróci z "zakończone": linia zostaje w 15/20, a akcje znikają.
- Status nie zmienia się sam po zakończeniu wszystkich działów.
- Przywrócenie z kosza do 10 nie zostawia wpisu w dzienniku (`forStatus(10)` zwraca null).
- Ręczne wywołanie endpointu może zapisać np. status 7 albo 10 bez produkcji.

### 2.5 Trzy mechanizmy usuwania i martwa flaga

- **Kosz** - status 25, odwracalny, w menu widoczny tylko dla `ROLE_ADMIN`.
- **Usuń trwale** - flaga `deleted = 1` (`POST /agreement_line/delete`, `ROLE_ADMIN`). Status
  zostaje 25. Wszystkie zapytania filtrują `deleted = 0`.
- **Usunięcie fizyczne** - usunięcie całego `Agreement` albo usunięcie linii w edycji zamówienia
  (`UpdateAgreementCommandHandler::deleteRemovedLines`).
- Flaga `archived` jest zawsze `false`, a mimo to czytają ją `AgreementsController::fetchSingle`
  i kryterium `archived` w obu repozytoriach.

### 2.6 Kto czyta status

| miejsce | zbiór |
|---|---|
| `hideArchive` (domyślnie włączone) w obu repozytoriach | ukrywa 15, 20, 25 |
| brak kryterium `status` | ukrywa 25 |
| `AgreementLineRMRepository::findActiveLines` | 5, 10 |
| kryterium `overdue` | ukrywa 15, 20, 25 |
| obłożenie, harmonogramy, metryki premiowe | wszystko oprócz 25 |
| `ProductionRepository::getNotCompletedAgreementLines` (podsumowanie "w toku") | 5, 10 |
| `CreateGhostTasksForPendingOrders` | tylko 5 |

### 2.7 Testy

- `tests/End2End/Modules/AgreementLine/AgreementLineStatusLogTest.php` - logi przy zmianie statusu.
- `tests/End2End/Modules/Production/ProductionStartLogTest.php`,
  `ProductionStartRefreshesReadModelTest.php` - zlecenie produkcji.
- `tests/Unit/Service/AgreementLine/ProductionCompletionDateResolverTest.php` - data ukończenia.
- Brak testów reguł przejść, bo reguł nie ma na serwerze.

## 3. Decyzje projektowe

**Polityka jako czysta klasa.** Reguły przejść żyją w jednej klasie bez zależności od Doctrine,
przyjmującej mały obiekt kontekstu. Dzięki temu cała tabela przejść ma test jednostkowy.

**Backend liczy dostępne akcje.** Read model dostaje pole `availableStatusTransitions`. Front tylko
łączy je z uprawnieniami użytkownika. Read model jest i tak przeliczany po każdej zmianie produkcji
(`UpdateStatusCommandHandler` -> `AgreementLineWasUpdatedEvent`), więc pole nie będzie nieaktualne.

**Status nie zmienia się sam.** Zakończenie produkcji nadal tylko udostępnia akcje. Przejście do
magazynu to decyzja człowieka (fizyczne przyjęcie towaru), nie skutek kliknięcia ostatniego działu.

**Kosz zostaje statusem.** Nie łączymy go z flagą `deleted`, bo kosz jest odwracalny i ma własną
listę w menu. Flaga `deleted` zostaje jako "usunięte trwale".

**Cel przywrócenia liczy serwer.** Klient wysyła "przywróć", a nie numer statusu.

## 4. Model

### 4.1 Enum `AgreementLineStatus`

`src/Module/Agreement/ValueObject/AgreementLineStatus.php`, `enum AgreementLineStatus: int` z
wartościami 5-25 i metodami:

- `label(): string` - klucz tłumaczenia,
- `isFinished(): bool` - 15, 20,
- `static active(): array` - [5, 10],
- `static hiddenByArchiveFilter(): array` - [15, 20, 25].

Stałe `AgreementLine::STATUS_*` zostają na czas migracji jako aliasy `AgreementLineStatus::X->value`,
a repozytoria przechodzą na metody enuma zamiast literalnych list.

### 4.2 `AgreementLineStatusContext`

Readonly DTO: `status`, `hasRealProduction` (produkcja niebędąca duchem), `isProductionCompleted`.
Fabryki: `fromEntity(AgreementLine)` i `fromReadModel(AgreementLineRM)`.

`status` jest nullable: w bazie produkcyjnej jest 8 linii z `status IS NULL` (lata 2022-2025, bez
produkcji, nieusuniętych). Polityka traktuje je jak "Oczekujące", bo tak zachowywał się front.
Do rozważenia w kroku 2: migracja ustawiająca im status 5 (wtedy też obejmie je generator duchów).

### 4.3 `AgreementLineStatusPolicy`

```php
public function availableTransitions(AgreementLineStatusContext $ctx): array; // StatusTransition[]
public function assertAllowed(AgreementLineStatusContext $ctx, StatusTransition $transition): void;
public function restoreTarget(AgreementLineStatusContext $ctx): AgreementLineStatus;
```

`StatusTransition` to enum akcji: `START_PRODUCTION`, `TO_WAREHOUSE`, `TO_ARCHIVE`, `TO_TRASH`,
`RESTORE`. Akcja, a nie status docelowy, bo `RESTORE` ma dwa możliwe cele, a `START_PRODUCTION` robi
więcej niż zmiana statusu.

Naruszenie reguły rzuca `StatusTransitionNotAllowedException` (HTTP 422 z przetłumaczonym
komunikatem).

## 5. Tabela przejść

| z \ akcja | START_PRODUCTION | TO_WAREHOUSE | TO_ARCHIVE | TO_TRASH | RESTORE |
|---|---|---|---|---|---|
| 5 Oczekujące | tak, gdy brak produkcji | - | - | tak | - |
| 10 W realizacji | - | gdy produkcja zakończona | gdy produkcja zakończona (P1) | tak | - |
| 15 Magazyn | - | - | tak | tak | - |
| 20 Archiwum | - | tak (P2) | - | tak | - |

Uprawnienia do akcji (P5): `TO_WAREHOUSE` i `TO_ARCHIVE` wymagają `ROLE_PRODUCTION`, `TO_TRASH`
i `RESTORE` wymagają `order.manage`. Polityka ich nie sprawdza - to zadanie kontrolera i frontu,
a polityka odpowiada tylko na pytanie, czy przejście jest dozwolone dla danej linii.
| 25 Kosz | - | - | - | - | tak -> 10 gdy jest produkcja, inaczej 5 |

"Produkcja zakończona" pozostaje zdefiniowana przez `ProductionCompletionDateResolverService` (P3).
Przejścia 15/20 -> 10 nie ma (P4).

## 6. Zapis

### 6.1 Komenda

`ChangeAgreementLineStatusCommand(int $agreementLineId, StatusTransition $transition, int $userId)`
i handler, który w transakcji:

1. ładuje linię, buduje kontekst,
2. `assertAllowed()`, dla `RESTORE` bierze cel z `restoreTarget()`,
3. ustawia status, `flush`,
4. loguje zdarzenie (rozdz. 6.3),
5. po commicie wysyła `AgreementLineWasUpdatedEvent`.

`START_PRODUCTION` nie idzie przez tę komendę. `ProductionController::startProduction` (docelowo
własny handler) woła `assertAllowed($ctx, START_PRODUCTION)` przed utworzeniem produkcji, żeby nie
dało się zlecić produkcji linii z kosza ani z archiwum.

### 6.2 Endpoint

`POST /agreement-line/{id}/status` z ciałem `{"transition": "to_warehouse"}`. Uprawnienie
zależy od akcji (rozdz. 5, P5), więc kontroler sprawdza je przez `denyAccessUnlessGranted()` po
odczytaniu akcji, a nie atrybutem na metodzie. Zawsze dochodzi `ASSIGNED_CUSTOMER`. Nieznana akcja
daje 400, brak uprawnienia 403, niedozwolone przejście 422.

Stary `POST /agreement_line/archive/{id}/{statusId}` na czas przejścia tłumaczy `statusId` na akcję
(15 -> `TO_WAREHOUSE`, 20 -> `TO_ARCHIVE`, 25 -> `TO_TRASH`, 5 i 10 -> `RESTORE`) i deleguje do
komendy. Inne wartości dają 400. Usuwamy go po przejściu frontu na nowy endpoint.

### 6.3 Dziennik

`AgreementActivityLogType::forStatus()` zastępujemy mapowaniem z akcji: `TO_WAREHOUSE` ->
`sent_to_warehouse`, `TO_ARCHIVE` -> `archived`, `TO_TRASH` -> `trashed` (nowy typ, P6),
`RESTORE` -> `restored` niezależnie od celu. Nowe klucze wymagają wpisów w
`translations/activity_log.*.yml`.

## 7. Front

- Jeden plik stałych: `definitions/agreementLineStatuses.js`. `menu.js` i `NavOrders.vue` go
  importują.
- `LineActions` i `LineActions2` przestają liczyć reguły. Widoczność akcji =
  `line.availableStatusTransitions.includes(x) && $user.can(...)`.
- Dla listy zamówień (encja, `/api/agreement-line/fetch`) pole liczy normalizer z tej samej polityki.
- Pozycja "Przenieś do kosza" dostaje `v-if="canTrash"`, a `canTrash` i przywrócenie sprawdzają
  `order.manage` (dziś `canTrash` sprawdza `CAN_ORDERS_DELETE` i nie jest użyty). Magazyn i
  Archiwum zostają przy `CAN_PRODUCTION`.
- Połączenie dwóch komponentów w jeden jest osobnym krokiem, gdy obie listy będą korzystać z read
  modelu.

## 8. Sprzątanie

- `POST /production/delete/{id}` i `api/production.js::delete` - usunąć, nieużywane.
- Pole `status` w `AgreementLineType` i ręczne `setStatus($oldStatus)` w `update()` - usunąć pole,
  przywracanie staje się zbędne. Test `testShouldIgnoreStatusChangeSentToUpdateEndpoint` zostaje.
- Flaga `archived` - usunąć odczyty, potem kolumnę migracją (oraz `isArchived` w read modelu).
- Uprawnienia w docblockach (`@isGranted` w `AgreementLineController`, `ProductionController`)
  zamienić na atrybuty, żeby nie zależeć od wielkości liter w parserze adnotacji.

## 9. Pytania do rozstrzygnięcia

Rozstrzygnięte (23.12.2026):

- **P1.** 10 -> 20 z pominięciem magazynu - **dozwolone**, jak dziś.
- **P2.** 20 -> 15 (powrót z archiwum do magazynu) - **dozwolone**, jak dziś.
- **P5.** Uprawnienia - **zgodnie z propozycją**: Magazyn i Archiwum `ROLE_PRODUCTION`, kosz
  i przywrócenie `order.manage`. Dziś kosz i przywrócenie wymagają `ROLE_PRODUCTION`, więc
  użytkownik z `order.manage` bez `ROLE_PRODUCTION` zyska te akcje, a użytkownik z
  `ROLE_PRODUCTION` bez `order.manage` je straci.

Otwarte:

- **P3.** Czy linia z samymi "nie dotyczy" ma móc trafić do magazynu? Dziś nie.
- **P4.** Co z linią w 15/20, której dział wrócił z "zakończone" (np. reklamacja)? Propozycja:
  status zostaje, ale dashboard "lista uwagi" pokazuje taki rozjazd. Alternatywa: przejście
  `REOPEN` do 10.
- **P6.** Czy przeniesienie do kosza ma mieć osobny typ logu (`agreement_line.trashed`)? Dziś
  dzieli `agreement_line.deleted` z trwałym usunięciem, więc w dzienniku nie da się ich odróżnić.
- **P7.** Czy obłożenie ma pomijać linie w statusie 5 (TODO w `ScheduleCapacityService`)?

## 10. Testy

- **Unit** `tests/Unit/Module/Agreement/AgreementLineStatusPolicyTest.php` - data provider z całą
  tabelą z rozdz. 5 (każda kombinacja status x akcja x produkcja x zakończenie), `restoreTarget()`.
- **Unit** enum - zbiory `active()` i `hiddenByArchiveFilter()`.
- **E2E** `ChangeAgreementLineStatusTest` - happy path dla każdej akcji z weryfikacją w bazie i
  w read modelu, 422 dla niedozwolonego przejścia, 400 dla nieznanej akcji, 403 bez uprawnienia
  i dla cudzego klienta.
- **E2E** `startProduction` - 422 dla linii w koszu i w archiwum.
- **E2E** stary endpoint - mapowanie `statusId` i 400 dla wartości spoza tabeli.
- Istniejący `AgreementLineStatusLogTest` dostosować do nowych typów logu.

## 11. Kolejność wdrożenia

1. Enum, kontekst, polityka, testy jednostkowe. Bez zmian zachowania.
2. Komenda, nowy endpoint, stary endpoint delegujący, testy E2E. Od tego momentu backend odrzuca
   niedozwolone przejścia.
3. `availableStatusTransitions` w read modelu i normalizerze, front na nowym endpoincie.
4. Sprzątanie z rozdz. 8, usunięcie starego endpointu.

Każdy krok to osobny commit. Po rozstrzygnięciu P1 i P2 tabela przejść nie blokuje niczego, co
użytkownicy robią dziś przez interfejs (poza zleceniem produkcji z kosza lub archiwum, którego front
i tak nie pokazuje). Realna zmiana w kroku 2 to uprawnienia z P5 - przed wdrożeniem warto sprawdzić,
kto ma `ROLE_PRODUCTION` bez `order.manage` i odwrotnie. P3, P4, P6 i P7 nie blokują kroków 1-3.
