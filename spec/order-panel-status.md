# Zmiana statusu z panelu zamówienia

Status: zaakceptowany 23.12.2026 (D1-D6, P1: wariant A). Rozdział 2 opisuje stan faktyczny
(grudzień 2026), rozdziały 3-6 docelowy kształt. Kontynuacja `spec/agreement-line-status.md` (polityka przejść, granty, endpoint).

## 1. Cel

Dziś status linii zmienia się tylko z menu akcji na listach zamówień i produkcji. Panel zamówienia
pokazuje status, ale nie pozwala go zmienić. Chcemy:

- zmieniać status z sekcji "Realizacja zamówienia" w panelu zamówienia,
- pokazywać tylko akcje, na które pozwala bieżący stan linii (polityka) i uprawnienia (granty),
- uruchamiać produkcję z panelu tym samym formularzem co z listy,
- po zmianie odświeżać widok, który otworzył panel (lista, kalendarz, dashboard, raport).

Poza zakresem: zmiana reguł przejść, nowe akcje, połączenie `LineActions` i `LineActions2`.

## 2. Stan faktyczny

### 2.1 Panel jest jeden na całą aplikację

`OrderPanelHost` (w `AppLayout`) renderuje jedyny `OrderPanelDrawer`, sterowany parametrem
`?panel=` w adresie. Otwierający (listy, `CalendarOrders`, `CalendarTasks`,
`ProductionPlanCalendar`, `AgreementLineHeading`) tylko zmieniają adres przez `openOrderPanel()`.
Panel nie ma więc rodzica, do którego mógłby zrobić `$emit`.

### 2.2 Powiadamianie widoku pod panelem

Przy zamknięciu panelu, jeśli w trakcie był zapis, `OrderPanelHost::onClosed()` emituje globalne
`agreementLineSaved` z id linii. Robi to dopiero po zniknięciu szuflady, bo przeładowanie może
przebudować wiersz, który ją otworzył. Słuchają: `OrdersList`, `AgreementLineListRM`,
`CalendarOrders`, `CalendarTasks`, `CalendarGeneral`, `Dashboard`, `OrdersCountMetric`,
`DifferencesReport`, `OnTimeReportDetails`. Osobne `statusUpdated` odświeża liczniki w
`NavOrders`.

Każdy słuchacz przeładowuje wszystko, mimo że zdarzenie niesie id linii:

| widok | reakcja | czego dotyczy zmiana linii |
|---|---|---|
| `OrdersList` | `fetchData()` - cała strona tabeli | jednego wiersza |
| `AgreementLineListRM` | `fetchData()` - cała strona tabeli | jednego wiersza |
| `CalendarOrders`, `CalendarTasks` | `loadMonth()` - cały miesiąc | zdarzeń jednej linii |
| `CalendarGeneral` | `loadEvents()` - obłożenie | sum dziennych |
| `Dashboard`, `OrdersCountMetric` | wszystkie źródła / szczegóły kafla | sum i list kafli |
| `DifferencesReport`, `OnTimeReportDetails` | cały raport | sum działów |

Akcje z menu na listach (`LineActions`, `LineActions2`, `StartProductionAction`) emitują
`lineChanged`, na które listy też odpowiadają pełnym `fetchData()`. `OrderEditHost` emituje
`agreementLineSaved` bez id (edycja zamówienia może dotknąć kilku linii).

Oba endpointy list (`/agreement-line/rm/orders`, `/agreement-line/rm/search`) przyjmują już kryterium
`agreementLineId` (`AgreementLineRMRepository::search()`), a `withoutProductionCriteria()` go nie
usuwa.

### 2.3 Sekcja "Realizacja zamówienia"

`SingleOrder.vue` -> `DetailsWidget.vue`: status jako wyłączona lista radiowa wszystkich statusów
(`agreementStatusesMap`), data dostawy, opis wymagań. Komentarz w komponencie opisuje stan sprzed
refaktoringu statusów. `SingleOrder.save()` nadal wysyła `status`, którego `AgreementLineType` już
nie ma (formularz ma `allow_extra_fields`, więc pole jest ignorowane).

### 2.4 Dane panelu

Panel czyta `POST /api/agreement-line/fetch` z `agreementLineId` (encja, grupy `_main`,
`_linePanel`), nie read model. Odpowiedź nie ma `availableStatusTransitions`, które listy dostają z
read modelu (`AvailableStatusTransitions::forReadModelRow()`). Polityka ma już
`AgreementLineStatusContext::fromEntity()`, używane przy starcie produkcji.

### 2.5 Start produkcji

`StartProductionAction` (szuflada z kalendarzem planu) potrzebuje od linii tylko `id`,
`confirmedDate` i `productions` (tablica). `StartProductionContext` używa `agreementLineSummary()`,
które przyjmuje także kształt encji (`Agreement`, `Product`). W panelu `orderData.productions` to
obiekt `{tasks, tags}`, więc trzeba przekazać przemapowany obiekt. Po sukcesie emituje
`statusUpdated` i `lineChanged`.

`POST /production/start/{agreementLine}` przełącza istniejące zadania prognozy (`isGhost`) na prawdziwe,
nadaje daty z harmonogramu, ustawia status linii na 10 i statusy zadań na "oczekuje".

### 2.6 Ryzyko: nieaktualny zapis panelu

`AgreementLineType::productions` to `CollectionType` z `allow_add`, `allow_delete` i
`by_reference: false`, a `AgreementLineController::update` po zapisie formularza woła
`UpdateStatusCommand` dla każdego zadania z ładunku. Panel otwarty przed zmianą statusu trzyma stan
zadań sprzed tej zmiany. Jeśli po starcie produkcji ktoś kliknie "Zapisz zmiany", panel wyśle stare
daty i statusy zadań, co najpewniej nadpisze harmonogram i cofnie statusy.

**Potwierdzone testem** (`tests/End2End/Modules/AgreementLine/StalePanelSaveTest.php`, krok 1):

- linia startowana z zadań prognozy: zapis panelu przywraca daty prognozy w miejsce dat z
  harmonogramu (2026-04-01 zamiast 2026-05-10); zadania zostają prawdziwe, status linii 10,
- linia startowana bez zadań prognozy: panel wysyła `productions: []`, `allow_delete` z
  `orphanRemoval` **usuwa wszystkie 5 zadań produkcyjnych**, a linia zostaje w statusie 10 bez
  produkcji.

To błąd już dziś, niezależny od tej funkcji: wystarczy, że ktoś inny (albo ta sama osoba w innej
karcie) uruchomi produkcję, gdy panel jest otwarty. D1/D2 chronią tylko własny panel, więc potrzebne
jest zabezpieczenie po stronie serwera (P1). Panel nigdy nie dodaje ani nie usuwa zadań produkcyjnych
(tylko zmienia daty, statusy i opis), więc `allow_add`/`allow_delete` nie służą żadnemu przepływowi
w UI.

## 3. Decyzje projektowe

- **D1 [przyjęte]** Niezapisane zmiany w panelu blokują zmianę statusu. Akcje są wtedy
  nieaktywne, z podpowiedzią "Zapisz albo odrzuć zmiany, aby zmienić status". Alternatywa
  (automatyczny zapis przed zmianą) łączy dwie operacje i komplikuje obsługę błędów.
- **D2 [przyjęte]** Po zmianie statusu panel zostaje otwarty i przeładowuje dane linii
  (cały `SingleOrder`, także zadania i dziennik). Wynika to wprost z 2.6: po zmianie stan w panelu
  jest nieaktualny.
- **D3 [przyjęte]** Panel bierze status i dozwolone przejścia z nowego
  `GET /agreement-line/{id}/status`, odczytywanego przy otwarciu i po każdej zmianie.
  Alternatywa (pole w `/api/agreement-line/fetch`) obciąża endpoint używany też przez stronicowane
  listy i miesza odczyt edycji z odczytem uprawnień.
- **D4 [przyjęte]** Widok pod panelem dowiaduje się przez istniejące `agreementLineSaved`,
  emitowane przy zamknięciu panelu, tak jak po zapisie. `statusUpdated` (liczniki menu) idzie od
  razu po zmianie. Natychmiastowe przeładowanie listy pod otwartym panelem też by działało, ale
  użytkownik patrzy wtedy na panel, a przebudowa wiersza otwierającego jest tym, czego host celowo
  unika.
- **D5** Te same reguły widoczności co na listach: `canApplyTransition(user, line, transition)`
  z `statusTransitions.js`, czyli przejście z serwera i grant z rozdz. 5a specu statusów.
  Zmiana przez `changeAgreementLineStatus()`, start przez `StartProductionAction`. Żadnych reguł
  liczonych w panelu.
- **D6 [przyjęte]** Tabele odświeżają tylko zmieniony wiersz (rozdz. 5.5): po
  `agreementLineSaved` z id i po `lineChanged` z menu akcji. Kalendarze zamówień i zadań, obłożenie,
  dashboard i raporty nadal przeładowują swój zakres, bo pokazują sumy albo układ zależny od wielu
  linii. Zawężenie kalendarzy do zdarzeń jednej linii wymaga nowego kryterium w ich endpointach i
  jest poza tym zakresem.

### 3.1 Pytania

- **P1 [rozstrzygnięte: A, zrobione w kroku 1]** Zabezpieczenie zapisu panelu po stronie serwera (2.6):
  - **A.** `AgreementLineController::update` przestaje dodawać i usuwać zadania: `productions` znika
    z formularza, daty są przepisywane ręcznie po `departmentSlug` (jak już statusy), a pozycja
    ładunku, której `isGhost` różni się od stanu w bazie, jest pomijana jako nieaktualna. Mała
    zmiana, usuwa utratę danych i oba potwierdzone scenariusze, ale nie chroni przed nadpisaniem
    zmian innej osoby w tym samym stanie (np. dwie osoby edytują daty).
  - **B.** Optymistyczna blokada: panel wysyła znacznik wersji linii z chwili odczytu, serwer
    odrzuca zapis (409), gdy linia albo jej zadania zmieniły się od tego czasu; panel proponuje
    przeładowanie. Ogólne, ale wymaga znacznika wersji (pole + migracja albo odcisk liczony z
    `updatedAt`) i obsługi 409 na froncie.

## 4. Backend

### 4.1 Odczyt statusu

`GET /agreement-line/{id}/status` w `AgreementLineStatusController` (trasa
`agreement_line_status_show`, `expose: true`), grant `production.panel` (ten sam, który otwiera
panel) i `ASSIGNED_CUSTOMER`. Odpowiedź:

```json
{
    "status": 10,
    "availableStatusTransitions": ["to_warehouse", "to_trash"]
}
```

`AvailableStatusTransitions` dostaje `forEntity(AgreementLine $line): string[]`, liczone przez
`AgreementLineStatusContext::fromEntity()`. Obie metody korzystają z jednego prywatnego mapowania
na wartości `StatusTransition`.

### 4.2 Zmiana i start

Bez zmian: `POST /agreement-line/{id}/status` i `POST /production/start/{agreementLine}`.

## 5. Front

### 5.1 Sekcja "Realizacja zamówienia"

Nowy komponent `modules/agreement/components/LineStatusActions.vue` w `DetailsWidget` (albo tuż nad
nim w `SingleOrder`), w miejsce listy radiowej:

- bieżący status jako etykieta (`definitions/agreementLineStatuses.js`),
- przyciski dla przejść, które przechodzą `canApplyTransition()`: "Do magazynu", "Do archiwum",
  "Do kosza", "Przywróć", "Rozpocznij produkcję",
- kosz z potwierdzeniem, jak na listach (`confirmable-action` albo `msgBoxConfirm`),
- przy `dirty` (D1) przyciski wyłączone z podpowiedzią,
- błąd z odpowiedzi (`error.response.data.error`) albo `statusChangeFailed`.

Repozytorium: `agreementLineStatusRepository.js` dostaje `fetchAgreementLineStatus(id)`.

### 5.2 Przepływ po zmianie

1. `LineStatusActions` wykonuje akcję i emituje `status-changed`.
2. `SingleOrder` przeładowuje dane (wydzielić obecny kod z `mounted()` do `load()`) i status, odświeża
   dziennik, emituje `statusUpdated` i `changed`.
3. `OrderPanelDrawer` przekazuje `changed` do hosta, a `OrderPanelHost` ustawia tę samą flagę co przy
   zapisie (`saved = true`), więc przy zamknięciu idzie `agreementLineSaved` (D4).

Zapis z panelu nadal zamyka szufladę (bez zmian).

### 5.3 Start produkcji z panelu

`StartProductionAction` jako szuflada zagnieżdżona w panelu (poziom z `parentSidebarLevel`), z
obiektem `{ ...orderData, productions: orderData.productions.tasks }`. Po `lineChanged` idzie
przepływ z 5.2.

### 5.4 Sprzątanie

- Usunąć `status` z ładunku `SingleOrder.save()` i z `orderData`, jeśli nic poza sekcją go nie czyta.
- Usunąć nieaktualny komentarz i listę radiową z `DetailsWidget`.
- `taskStatuses` w `OrderPanelDrawer` i `SingleOrder` zbędne, jeśli lista radiowa znika.

### 5.5 Odświeżanie jednego wiersza w tabelach (D6)

`OrdersList` i `AgreementLineListRM` dostają `refreshLine(lineId)` zamiast pełnego `fetchData()`
w reakcji na `agreementLineSaved` z id i na `lineChanged`:

1. To samo zapytanie co `fetchData()` (te same kryteria z widoku, w `OrdersList` także zakres
   `status` ze strony), bez `page`, z dodatkowym `agreementLineId`. Dzięki temu serwer sam rozstrzyga,
   czy linia nadal pasuje do filtrów, a wiersz przechodzi przez ten sam mapper
   (`availableStatusTransitions`, filtr klienta).
2. Wynik z wierszem, który jest na stronie -> podmiana w miejscu. Wiersz zostaje na swojej pozycji,
   nawet jeśli zmieniła się wartość sortowania, żeby tabela nie skakała pod kursorem.
3. Pusty wynik -> linia wypadła z widoku (np. trafiła do archiwum na liście aktywnych). Wiersz znika
   ze strony, `totalCount` maleje o 1. Strona ma wtedy o jeden wiersz mniej do następnego pełnego
   pobrania (zmiana strony, filtra, sortowania) - świadomie, bez dociągania wiersza z kolejnej strony.
4. Linii nie ma na stronie (zmiana przyszła z panelu otwartego np. z kalendarza w innej karcie
   historii) -> nic.
5. `agreementLineSaved` bez id (`OrderEditHost`) albo błąd zapytania -> pełne `fetchData()`.

Bez globalnej nakładki `loading`; co najwyżej przygaszenie odświeżanego wiersza. Przetwarzanie
wierszy po odpowiedzi (`data.data.forEach(...)` w `AgreementLineListRM`) trzeba wydzielić do
funkcji używanej przez oba przypadki. Logikę podmiany/usunięcia (punkty 2-4) trzymać w jednej
funkcji pomocniczej w `modules/agreement/`, wspólnej dla obu list.

## 6. Uprawnienia

Bez nowych grantów. Panel otwiera `production.panel`, akcje wymagają grantów z rozdz. 5a specu
statusów (`order.status:*`, `production.start`). Przycisk "Zapisz zmiany" nadal zależy od
`CAN_PRODUCTION` - to osobny temat migracji `ROLE_PRODUCTION`. Użytkownik bez `CAN_PRODUCTION`, ale
z grantem statusu, będzie mógł zmienić status w panelu, choć nie zapisze innych pól. To zgodne z
listami, gdzie dziś decyduje tylko grant.

## 7. Testy

- **E2E** (najpierw) potwierdzenie 2.6: linia z zadaniami prognozy, start produkcji, potem
  `PUT /agreement_line/update/{id}` z ładunkiem sprzed startu. Wynik rozstrzyga, czy D1/D2 to tylko UX,
  czy ochrona danych. Jeśli nadpisanie się potwierdzi, zostaje to jako test regresji po stronie
  frontu (D1) albo osobne zadanie na zabezpieczenie serwera.
- **E2E** `GET /agreement-line/{id}/status`: przejścia dla linii aktywnej, w koszu i w produkcji,
  403 bez `production.panel` i dla cudzego klienta (`ROLE_CUSTOMER`).
- **Unit** `AvailableStatusTransitions::forEntity()` zgodne z `forReadModelRow()` dla tego samego
  stanu.
- **Jest** `LineStatusActions`: widoczność według przejść i grantów, blokada przy `dirty`, emisja
  `status-changed` po sukcesie, komunikat błędu przy 422.
- **Jest** funkcja pomocnicza z 5.5: podmiana w miejscu, usunięcie i zmniejszenie `totalCount` przy
  pustym wyniku, brak zmian dla linii spoza strony.
- **E2E** `/agreement-line/rm/orders` i `/agreement-line/rm/search` z kryteriami listy i
  `agreementLineId`: zwraca wiersz, gdy pasuje, i pusty wynik, gdy linia wypadła z filtra (np.
  `hideArchive` po przeniesieniu do archiwum).

## 8. Kolejność wdrożenia

1. Test E2E z 2.6 i zabezpieczenie serwera według P1 (wariant A). **Zrobione.**
   `AgreementLineType` nie ma już `productions` (usunięty nieużywany `ProductionType`).
   `AgreementLineController::update` dopasowuje pozycje po `departmentSlug`, pomija te z innym
   `isGhost` niż w bazie, przepisuje `dateStart`, `dateEnd`, `title`, `description` i dopiero potem
   zapisuje. Blokada zmiany statusu zadania prognozy działa teraz przed zapisem, więc błąd nie
   zostawia częściowo zapisanej linii.
2. Odświeżanie jednego wiersza w tabelach (5.5). Niezależne od panelu - poprawia też dzisiejsze
   akcje z menu na listach. **Zrobione.** `applyRefreshedRow()` w
   `modules/agreement/listRowRefresh.js`, `refreshLine()` w `OrdersList` i `AgreementLineListRM`
   (na `agreementLineSaved` i `lineChanged`). W `AgreementLineListRM` zastąpiło też
   `fetchSingleLine()` po zmianie statusu zadania, które nie działało (odpowiedź
   `GET /agreement-line/rm/{id}` jest opakowana w `data`, więc wiersz nigdy nie był podmieniany);
   nieużywane już `rmFetchSingle()` usunięte z repozytorium frontu, endpoint zostaje.
3. `GET /agreement-line/{id}/status` i `forEntity()` z testami. **Zrobione.** Trasa
   `agreement_line_status_show` w `fos_js_routes.json`; testy: unit `AvailableStatusTransitionsTest`
   (zgodność z `forReadModelRow()`), E2E `AgreementLineStatusShowTest` i wiersz w
   `CustomerOwnershipTest`.
4. `LineStatusActions` w panelu, przeładowanie i powiadamianie (5.1, 5.2), test jest.
   **Zrobione.** Jest nie montuje komponentów Vue (brak `@vue/test-utils`, środowisko `node`), więc
   logika akcji (widoczność, kolejność, blokada przy `dirty`, komunikat błędu) siedzi w
   `modules/agreement/panelStatusActions.js` i to ją pokrywa test; komponent tylko ją wywołuje.
   Lista radiowa statusów zniknęła z `DetailsWidget` już w tym kroku, reszta z 5.4 zostaje na krok 6.
5. Start produkcji z panelu (5.3). **Zrobione.** `panelStatusActions()` zwraca start jako pierwszą
   akcję z `opensForm: true`; `LineStatusActions` emituje wtedy `start-production`, a `SingleOrder`
   otwiera `StartProductionAction` (zagnieżdżona szuflada, zadania bez `custom_task`). Po starcie
   panel przeładowuje linię i status jak w 5.2.
6. Sprzątanie z 5.4. **Zrobione.** `status` zniknął z ładunku `SingleOrder.save()`; w `orderData`
   zostaje, bo czyta go `StartProductionContext`. Z `DetailsWidget` usunięte `status`, nieaktualny
   komentarz i propsy `taskStatuses`/`hasGhost`; `taskStatuses` zniknęło też z `SingleOrder`,
   `OrderPanelDrawer` i trasy `agreement-line`.

Każdy krok to osobny commit.
