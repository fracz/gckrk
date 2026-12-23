# 13: Kolejność nicków → równomierne wspomnienia w rytmie prezentacji

**What to build:** Organizator ustala kolejność autorów i miejsc na wspomnienia w opowieści, a generator rozdziela osoby równomiernie między te miejsca. Nowe osoby dopisują się na końcu kolejności, a aktualizacje zachowują spójność wypowiedzi i miesięczny rytm prezentacji.

**Blocked by:** 05.

**Status:** ready-for-agent

- [ ] Konfiguracja zawiera trwałą kolejność nicków, którą organizator może ręcznie zmienić.
- [ ] Odświeżenie dopisuje nowych uczestniczących autorów na końcu w stabilnej kolejności i nie przestawia wcześniej zapisanych nicków. Puste zaproszenia nie zapełniają listy uczestników.
- [ ] Pełne i celowane odświeżanie wspomnień respektuje istniejącą kolejność; ręczna zmiana kolejności jest widoczna po kolejnym budowaniu.
- [ ] Konfiguracja układu pozwala jawnie określić kolejność miesięcy, wydarzeń, dostępnych bloków statystyk i miejsc na wspomnienia, bez implementowania tu nowych źródeł statystycznych.
- [ ] Domyślny rytm przeplata miesiące z eventami, statystyki i wspomnienia. Działa również konfiguracja o innej liczbie miejsc na wspomnienia.
- [ ] Autorzy są dzieleni na kolejne grupy zgodne z kolejnością nicków; liczebności grup różnią się najwyżej o jedną osobę, niezależnie od długości tekstów.
- [ ] Jeśli autorów jest mniej niż miejsc, zajęte miejsca są rozłożone w opowieści zamiast skupiać wszystkie wspomnienia wyłącznie na początku.
- [ ] Wszystkie części tekstu i zdjęcia jednej osoby zostają w jednym bloku. Dodanie autora może zmienić granice bloków, ale nie względną kolejność istniejących osób.
- [ ] Puste miejsca i puste zgłoszenia nie tworzą slajdów, a licznik wspomnień odpowiada niepustym zgłoszeniom uczestniczącym w pokazie, nie wszystkim rekordom formularza.
- [ ] Ręcznie sprawdzono przypadki bez zgłoszeń oraz z mniejszą, równą i większą liczbą autorów niż miejsc, ręczne przestawienie nicków i dopisanie nowego autora. Do prób można wykorzystać lokalne kopie danych bez zmieniania produkcyjnej bazy.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Rozkład jest równoważony według liczby osób, nie liczby slajdów ani długości wypowiedzi.
