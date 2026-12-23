# 06: Katalog Małopolski → wybrane, trwałe eventy

**What to build:** Organizator odświeża katalog eventów z Małopolski, wybiera wydarzenia do prezentacji i może dopisać zewnętrzny kod GC. Katalog służy do selekcji, natomiast raz zapisane opracowanie eventu pozostaje pod kontrolą redakcyjną.

**Blocked by:** 01.

**Status:** done

- [ ] CLI odświeża kandydatów dla skonfigurowanego roku i Małopolski na podstawie dostępnych danych, uwzględniając właściwe typy eventów.
- [ ] Przynależność do roku wynika z daty odbywania się eventu, nie z samej publikacji listingu. Braki dat są jawne i nie są po cichu zastępowane inną semantyką.
- [ ] Katalog udostępnia dostępne podstawowe informacje i kody GC potrzebne do selekcji, ale nie deklaruje pełnego pokrycia platformy bez podstaw w źródle.
- [ ] Organizator może utworzyć trwałą konfigurację wybranego eventu i obejrzeć go w prezentacji, bez automatycznego dołączania reszty katalogu.
- [ ] Jawnie podany GC spoza katalogu lub regionu można rozwiązać z dostępnego źródła i opracować w ten sam sposób. Brak danych nie tworzy pozornie poprawnego pustego wydarzenia.
- [ ] Konfiguracja pozwala zmieniać tytuł, organizatorów, datę wyświetlaną i punkty opisowe niezależnie od katalogu.
- [ ] Odświeżenie katalogu nie zmienia konfiguracji istniejących eventów, ich tekstów, zdjęć, układu ani decyzji o dołączeniu do prezentacji.
- [ ] Sam katalog nie pobiera galerii; niewybrane rekordy nie generują slajdów.
- [ ] Ręcznie zademonstrowano wybór z rzeczywistego katalogu, dodanie wydarzenia spoza niego i ponowne odświeżenie po ręcznych zmianach konfiguracji.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Opracowanie wszystkich kandydatów nie jest warunkiem ukończenia ticketu.

## Comments

- 2026-12-23: Organizator zaakceptował wybór 97 eventów, w tym dwóch mega spoza regionu, i zamknął zadanie. Układ miesięcy, statystyk i wspomnień pozostaje w zadaniu 13; serie w zadaniu 08. Wizualny przegląd prezentacji nie został przeprowadzony w ramach demonstracji CLI.
