# ADR: Decyzja o wersjonowaniu opisów AI

> **Data utworzenia:** 2025-01-27  
> **Status:** ⛔ Zastąpiona 2026-12-21, zob. [Stan obecny](#-stan-obecny-2026-12-21)  
> **Kategoria:** technical  
> **Zadanie:** TASK-031

## 🎯 Kontekst

System MovieMind API generuje opisy filmów, seriali i osób przy użyciu AI. Obecnie istnieje niespójność w podejściu do przechowywania opisów:

1. **Normalna generacja** (`RealGenerateMovieJob::persistDescription()`): używa **upsert** - zastępuje istniejący opis dla kombinacji `(movie_id, locale, context_tag)`
2. **Regeneracja** (`RegenerateMovieDescriptionJob`): używa **wersjonowania** - archiwizuje stary opis i tworzy nowy z incremented `version_number`

Dodatkowo, w bazie danych istnieje migracja `2025_12_20_151647_add_versioning_to_movie_descriptions_table.php`, która dodaje pola `version_number` i `archived_at`, ale nie jest w pełni wykorzystywana.

## 🆕 Stan obecny (2026-12-21)

> Decyzja „Opcja 1: upsert, bez wersjonowania” z 2025-01-27 jest **nieaktualna (superseded)**. Kod nie usunął
> wersjonowania, tylko je rozwinął. W praktyce działa **Opcja 3 (hybryda)**, bez feature flagi: normalna generacja robi
> upsert, a regeneracja tworzy nową wersję i archiwizuje poprzednią.

### Co jest wdrożone

| Element | Gdzie | Co robi |
|---------|-------|---------|
| Kolumny wersjonowania (filmy) | `api/database/migrations/2025_12_20_151647_add_versioning_to_movie_descriptions_table.php` | Dodaje `version_number` (domyślnie 1) i `archived_at` (nullable) oraz indeks `movie_descriptions_versioning_index` na `(movie_id, locale, context_tag, version_number)` |
| Częściowy indeks unikalny (filmy) | ta sama migracja | Usuwa `UNIQUE (movie_id, locale, context_tag)` i tworzy `movie_descriptions_unique_active ... WHERE archived_at IS NULL`, czyli jeden **aktywny** opis na wariant (tylko PostgreSQL) |
| Kolumny wersjonowania (seriale, programy TV) | `api/database/migrations/2025_01_27_000110_create_tv_series_descriptions_table.php`, `api/database/migrations/2025_01_27_000130_create_tv_show_descriptions_table.php` | `version_number` i `archived_at` są od początku, ale unikalność jest nadal **pełna** (`UNIQUE (tv_*_id, locale, context_tag)`), bez warunku `archived_at IS NULL` |
| Modele | `api/app/Models/MovieDescription.php`, `TvSeriesDescription.php`, `TvShowDescription.php` | `version_number` i `archived_at` w `$fillable` i `$casts` |
| Regeneracja = nowa wersja | `api/app/Jobs/RegenerateMovieDescriptionJob.php` (ok. linii 105–145), `RegenerateTvSeriesDescriptionJob.php`, `RegenerateTvShowDescriptionJob.php` (ok. linii 100–140) | Ustawia `archived_at = now()` na starym opisie, tworzy nowy z `version_number = max + 1` i przestawia `default_description_id` na nowy |
| Normalna generacja = upsert | `api/app/Jobs/RealGenerateMovieJob.php::persistDescription()` (ok. linii 440–459), `MockGenerateMovieJob.php::persistDescription()` | Szuka po `(movie_id, locale, context_tag)` i nadpisuje znaleziony rekord albo tworzy nowy |
| Testy | `api/tests/Unit/Jobs/RegenerateMovieDescriptionJobVersioningTest.php`, `api/tests/Feature/MoviesApiTest.php` (unikalność aktywnego opisu), `api/tests/Feature/PostgreSQLSpecificTest.php` | Archiwizacja i inkrementacja wersji przy regeneracji; drugi aktywny opis dla tego samego wariantu rzuca `QueryException` |

### Czego nie ma (świadomie poza zakresem)

- API nie udostępnia historii ani konkretnej wersji (brak `?version=` i `?history=`), zwraca opis wskazany przez
  `default_description_id`.
- Brak feature flagi `description_versioning` i brak sprzątania starych wersji.

### Znane luki (do osobnego zadania)

1. **Seriale i programy TV:** pełny `UNIQUE (tv_*_id, locale, context_tag)` nie pozwala na zarchiwizowany i aktywny
   rekord tego samego wariantu naraz, więc `RegenerateTvSeriesDescriptionJob` i `RegenerateTvShowDescriptionJob` przy
   `create()` złamią ograniczenie. Potrzebna jest migracja analogiczna do filmowej (częściowy indeks `WHERE archived_at
   IS NULL`).
2. **Upsert ignoruje `archived_at`:** `persistDescription()` nie filtruje `whereNull('archived_at')`, więc po
   regeneracji może nadpisać zarchiwizowaną wersję zamiast aktywnej.

---

## 📋 Analiza opcji

### Opcja 1: Utrzymać obecne podejście (upsert) ~~✅ WYBRANA~~ (zastąpiona, zob. Stan obecny)

**Mechanizm:**
- Jeden aktywny opis na kombinację `(movie_id, locale, context_tag)`
- Nowa generacja zastępuje istniejący opis
- Unikalność: `UNIQUE (movie_id, locale, context_tag)`

**Zalety:**
- ✅ Prosta implementacja - jeden rekord na kombinację
- ✅ Mniejsze zużycie miejsca - brak historii
- ✅ Szybsze zapytania - prostsze indeksy
- ✅ Spójność - zawsze najnowsza wersja
- ✅ Łatwiejsze cache - jeden klucz cache per kombinacja

**Wady:**
- ❌ Brak historii - nie można cofnąć do poprzedniej wersji
- ❌ Brak audytu - nie widać zmian w czasie
- ❌ Utrata danych - stary opis jest tracony
- ❌ Brak porównań - nie można porównać wersji

### Opcja 2: Pełne wersjonowanie

**Mechanizm:**
- Wszystkie wersje opisów są zachowane
- Archiwizacja starych wersji (`archived_at IS NOT NULL`)
- Unikalność: `UNIQUE (movie_id, locale, context_tag) WHERE archived_at IS NULL`

**Zalety:**
- ✅ Historia zmian - wszystkie wersje zachowane
- ✅ Możliwość rollbacku - powrót do poprzedniej wersji
- ✅ Audyt - śledzenie zmian w czasie
- ✅ Porównywanie wersji - analiza jakości
- ✅ Spójność z `RegenerateMovieDescriptionJob`

**Wady:**
- ❌ Większe zużycie miejsca - więcej rekordów
- ❌ Złożoność zapytań - filtrowanie po `archived_at IS NULL`
- ❌ Złożoność cache - potrzeba uwzględnienia wersji
- ❌ Migracja danych - konwersja istniejących rekordów
- ❌ Zmiany w API - nowe parametry (`version`, `history`)

### Opcja 3: Hybrydowe podejście

**Mechanizm:**
- Upsert dla normalnej generacji
- Wersjonowanie tylko dla regeneracji (już zaimplementowane)
- Feature flag `description_versioning` do kontroli

**Zalety:**
- ✅ Zachowuje prostotę dla normalnej generacji
- ✅ Wersjonowanie dla regeneracji (gdy potrzebne)

**Wady:**
- ❌ Niespójność - różne podejścia dla różnych scenariuszy
- ❌ Złożoność - trzeba zarządzać dwoma mechanizmami

## ✅ Decyzja (historyczna, 2025-01-27, zastąpiona)

> ⛔ Ta sekcja opisuje pierwotną decyzję. Zalecane w niej uproszczenie regeneracji do upsert nie zostało wdrożone.
> Aktualny stan opisuje sekcja [Stan obecny](#-stan-obecny-2026-12-21).

**Wybrano: Opcja 1 - Utrzymać obecne podejście (upsert)**

### Uzasadnienie

1. **Faza projektu:** System jest w fazie MVP → produkcja, gdzie priorytetem jest prostota i wydajność
2. **Brak wymagań:** Obecnie nie ma wymagań biznesowych dotyczących historii zmian opisów
3. **Prostota:** Upsert jest prostszy w implementacji i utrzymaniu
4. **Wydajność:** Mniejsze zużycie miejsca i szybsze zapytania
5. **Spójność:** Uproszczenie kodu - usunięcie niespójności między normalną generacją a regeneracją

### Konsekwencje

1. **Kod:**
   - Utrzymać `persistDescription()` z upsert
   - Uprościć `RegenerateMovieDescriptionJob` - użyć upsert zamiast wersjonowania
   - Opcjonalnie: usunąć pola `version_number` i `archived_at` z modeli (lub pozostawić dla przyszłości)

2. **Baza danych:**
   - Utrzymać unikalność: `UNIQUE (movie_id, locale, context_tag)`
   - Pola `version_number` i `archived_at` mogą pozostać (dla przyszłości), ale nie są używane

3. **API:**
   - Brak zmian w API
   - Brak parametrów `version` lub `history`

4. **Cache:**
   - Brak zmian - jeden klucz cache per kombinacja

## 🔄 Plan migracji (przyszłość)

Jeśli w przyszłości pojawi się potrzeba pełnego wersjonowania, plan migracji:

1. **Faza 1: Przygotowanie**
   - Dodać feature flag `description_versioning`
   - Przygotować migrację danych (opcjonalnie)

2. **Faza 2: Implementacja**
   - Zmienić `persistDescription()` na wersjonowanie (archiwizacja + nowy rekord)
   - Dodać cleanup - automatyczne usuwanie starych wersji (np. starszych niż 6 miesięcy)
   - Rozszerzyć API - parametry `?version=X` i `?history=true`

3. **Faza 3: Cache i optymalizacja**
   - Zaktualizować cache - uwzględnienie wersji w kluczach
   - Dodać endpointy - historia wersji, porównywanie, rollback

4. **Faza 4: Wdrożenie**
   - Włączyć feature flag na stagingu
   - Testy i monitoring
   - Rollout na produkcję

## 📌 Warunki zmiany na pełne wersjonowanie

Pełne wersjonowanie powinno być rozważone, gdy:

1. ✅ Pojawi się wymaganie biznesowe dotyczące historii zmian
2. ✅ Potrzebny będzie audyt zmian opisów
3. ✅ Użytkownicy będą potrzebować możliwości rollbacku
4. ✅ System będzie stabilny i gotowy na większą złożoność
5. ✅ Będzie wystarczająca pojemność bazy danych

## 🔗 Powiązane dokumenty

- [TASK-031](../issue/pl/TASKS.md#task-031)
- [TASK-012](../issue/pl/TASKS.md#task-012) - Lock + Multi-Description Handling
- [TASK-024](../issue/pl/TASKS.md#task-024) - Baseline Locking Plan
- [AI Baseline Locking Plan](./AI_BASELINE_LOCKING_PLAN.md)
- [AI Baseline Locking Rollout](./AI_BASELINE_LOCKING_ROLLOUT.md)

## 📝 Notatki implementacyjne

### Obecna implementacja

**Normalna generacja:**
```php
// api/app/Jobs/RealGenerateMovieJob.php:467-486
private function persistDescription(...) {
    $existing = MovieDescription::where(...)->first();
    if ($existing) {
        $existing->fill($attributes);
        $existing->save(); // ZASTĘPUJE istniejący
        return $existing->fresh();
    }
    return MovieDescription::create(...);
}
```

**Regeneracja (niespójne):**
```php
// api/app/Jobs/RegenerateMovieDescriptionJob.php:105-126
// Archive old description (versioning)
$description->update(['archived_at' => now()]);
// Create new description with incremented version number
$newDescription = MovieDescription::create([
    'version_number' => $maxVersion + 1,
    ...
]);
```

### Rekomendowane zmiany (opcjonalne)

1. **Uprościć `RegenerateMovieDescriptionJob`:**
   - Użyć upsert zamiast archiwizacji
   - Usunąć logikę `version_number`

2. **Opcjonalnie usunąć pola z modeli:**
   - `version_number` i `archived_at` z `fillable` (lub pozostawić dla przyszłości)

3. **Dokumentacja:**
   - Zaktualizować dokumentację API - opisanie podejścia upsert
   - Dodać notatkę o możliwości przyszłego wersjonowania

---

**Ostatnia aktualizacja:** 2026-12-21  
**Status decyzji:** ⛔ Zastąpiona: wdrożone wersjonowanie przy regeneracji (hybryda, Opcja 3 bez flagi)

