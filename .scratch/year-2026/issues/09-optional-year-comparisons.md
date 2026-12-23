# 09: Wybrana statystyka → porównanie 2026 z ponownie pobranym 2025

**What to build:** Organizator włącza porównanie wyłącznie dla wybranych statystyk i odświeża obie strony porównania w jednej operacji. Prezentacja pokazuje bieżący wynik oraz zmianę, a awaria nie miesza nowego roku z nieudanym odświeżeniem poprzedniego.

**Blocked by:** 04.

**Status:** ready-for-agent

- [ ] Porównanie jest opcją pojedynczej definicji, domyślnie wyłączoną. Odświeżenie statystyki bez porównania nie pobiera poprzedniego roku.
- [ ] Włączone porównanie pobiera na nowo dane obu lat z odpowiednimi okresami i zgodnymi filtrami. Nie używa archiwalnego wyniku prezentacji 2025 jako domyślnej bazy i nie nadpisuje tego archiwum.
- [ ] Walidacja rozróżnia wyniki okresowe od bieżącego lub całościowego stanu. Brak wsparcia historycznego jest jawny, zamiast tworzyć fikcyjne porównanie roczne.
- [ ] Pozycje rankingu są dopasowywane po wiarygodnej tożsamości źródłowej, nie po miejscu w tabeli lub podobieństwie wyświetlanej nazwy.
- [ ] Pozycja spoza początkowego Top N poprzedniego roku jest odszukiwana z wystarczającym zakresem danych albo ma oznaczony niedostępny wynik. Nie jest automatycznie traktowana jako zero.
- [ ] Liczniki i rankingi mogą pokazać bieżącą wartość oraz poprzednią wartość lub zmianę liczbową. Opcjonalny procent poprawnie rozróżnia zero i brak danych w bazie.
- [ ] Para jest zapisywana dopiero po poprawnym pobraniu i walidacji obu stron. Błąd jednej strony zachowuje całą wcześniejszą parę.
- [ ] Brak wcześniejszej poprawnej pary jest raportowany jako niedostępność, a nie zastępowany zerami lub mieszaną parą.
- [ ] Awaria jednego porównania nie blokuje zapisania innych poprawnie odświeżonych statystyk. Raport wskazuje zachowane dane i ich rzeczywiste daty.
- [ ] Samo budowanie oblicza prezentację z zapisanych wyników i nie odświeża źródeł.
- [ ] Ręcznie zademonstrowano porównanie rankingu i licznika, przestawienie kolejności uczestników, brak pozycji w pierwszej partii danych, zerową bazę oraz awarię jednej strony.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Wszystkie próby błędów i danych brzegowych muszą pozostawić źródłową bazę bez zmian.
