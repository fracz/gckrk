# 08: Jawna seria eventów → wspólna opowieść

**What to build:** Organizator definiuje serię jako listę kodów GC i przygotowuje wspólną opowieść z opisem, zdjęciami jej wydarzeń oraz objaśnionymi liczbami. Seria może zastąpić oddzielne omówienia poszczególnych spotkań zgodnie z konfiguracją prezentacji.

**Blocked by:** 06, 07.

**Status:** done

- [ ] Konfiguracja serii jawnie wskazuje kody GC; podobieństwo tytułów nie dodaje członków automatycznie.
- [ ] Nieznany lub powtórzony członek jest walidowany i raportowany zamiast tworzyć mylące podsumowanie.
- [ ] Seria ma własny tytuł, opis, daty wyświetlane, organizatorów i pozycję w prezentacji.
- [ ] Można zebrać materiały wskazanej serii, korzystając z obsługi jej eventów i ponownie wykorzystując już pobrane galerie.
- [ ] Wybór zdjęć może pochodzić z wielu eventów serii i własnych materiałów, z zachowaniem identyfikatorów, źródeł i autorstwa.
- [ ] Podgląd i gotowy pokaz obsługują wspólną okładkę oraz sekwencję zdjęć serii.
- [ ] Liczby mają określone znaczenie i zakres źródła. Można wykorzystać kompletne dostępne dane albo jawne dane ręczne; niepełne logi nie są przedstawiane jako pełna frekwencja.
- [ ] Członkowie serii nie pojawiają się dodatkowo jako osobne slajdy bez jawnej decyzji w konfiguracji.
- [ ] Ponowne pobranie danych członków i zdjęć nie zmienia zapisanego składu, opisu ani wyboru fotografii serii.
- [ ] Ręcznie pokazano serię przynajmniej dwóch wydarzeń, z fotografiami z różnych spotkań i poprawnie opisanym podsumowaniem.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Automatyczne rozpoznawanie serii oraz udawanie kompletnych statystyk frekwencji pozostają poza zakresem.

## Comments

- 2026-12-23: Organizator zaakceptował opracowanie serii i zamknął zadanie. Statystyki pochodzą z dostępnych logów Attended w GeoPulse; ich zakres i ograniczenia opisano w dokumentacji generatora.
