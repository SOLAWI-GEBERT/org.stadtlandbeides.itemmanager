# Itemmanager (org.stadtlandbeides.itemmanager)

Itemmanager manages the line items of memberships that are paid by payment plan. It was written for
CSA farms (community supported agriculture, German "Solawi"), where the price field values of a price set are
the shares a member books for a season, and where prices and shares change every year.

![SEPA assignment for all members](doc/img/sepa-alle-chip.jpg)

**Documentation:** the complete user and admin handbook is in German: [doc/de/README.md](doc/de/README.md).
This README is the English summary.

## What it does

| Area | Function | Where |
|---|---|---|
| Settings | Periods per price set (number of instalments, unit, start day) and a successor for every price field value | Administer → CiviMember → Itemmanager Settings |
| Payment plan | Membership Extras takes the number of instalments from the Itemmanager periods | New membership → payment plan |
| Renewal | Renew a membership into the successor price set with a new payment plan | Contact → tab "Anteil Übersicht" → "Solawi Verlängerung" |
| Contact tab | Booked period and quantity per membership, cleanup of orphaned payment relations | Contact → tab "Anteil Übersicht" |
| Line items | Edit, cancel and add line items of a contribution, optionally for all future instalments | Contribution view / edit |
| Maintenance | Find and repair deviations for all members: prices, labels, instalment day, orphaned relations, missing instalments | Administer → CiviMember → Itemmanager Maintenance |
| Future scan | The same checks for one contact, plus the composition of each instalment | Contribution list → "Scan Future Items" |
| Update items | The maintenance page limited to one contact | Contact tab → "Posten aktualisieren" |
| SEPA assignment | Link CiviSEPA debits to instalments, for one contact or for all members | Contact tab → "SEPA-Zahlungen verknüpfen"; Administer → CiviMember → Itemmanager SEPA Assignment |
| AI assistant (optional) | Proposes SEPA links in a chat; a person confirms each proposal | SEPA assignment for all members |

## Operating concept

The extension assumes the way of working of the CSA it was built for:

* The instalments of the Membership Extras payment plan are used **for billing only**. They are the basis for
  invoices and the yearly statement.
* SEPA mandates are created **by hand** in CiviSEPA with their own recurring contribution. CiviSEPA does not read
  the instalments, and changing an instalment never changes a debit.
* Linking a debit to an instalment is **optional**. It records a payment on the instalment, so the instalment
  becomes "Completed". After linking, both the SEPA contribution and the instalment are completed. That is intended.
* Automatic renewal by Membership Extras is not used. Renewal is started by hand in Itemmanager.

## Requirements

| Component | Note |
|---|---|
| CiviCRM | 6.21 or newer; the end to end tests run on CiviCRM 6.21 with Joomla 6 |
| PHP | 8.3 to 8.5; the tests run on PHP 8.5 |
| [Membership Extras](https://civicrm.org/extensions/membership-extras) (`uk.co.compucorp.membershipextras`) | required |
| [CiviSEPA](https://github.com/Project60/org.project60.sepa) (`org.project60.sepa`) | required |
| FormBuilder (`org.civicrm.afform`), SearchKit (`org.civicrm.search_kit`) | required, part of CiviCRM |

Installing the extension changes three columns of the core table `civicrm_line_item` (`unit_price`,
`line_total`, `tax_amount`) from `DECIMAL(20,2)` to `DECIMAL(20,4)`, so that a yearly price divided by twelve
(for example 1000 € / 12 = 83.3333 €) is stored without loss. Contributions keep two decimal places.
After a CiviCRM core upgrade check that these columns still have four decimal places.

## Installation

```bash
cd <civicrm extension directory>
git clone https://github.com/SOLAWI-GEBERT/org.stadtlandbeides.itemmanager.git
```

Then enable "Itemmanager" under Administer → System Settings → Extensions, or with `cv en itemmanager`.
Membership Extras and CiviSEPA must be installed first. Branch `dev` is the development line, `main` holds the
releases.

## Getting started

1. Create a price set for the season with one price field value per share, the amount being the **yearly** price.
2. Open Administer → CiviMember → Itemmanager Settings and press "Synchronisieren". Every price set gets a period
   and every price field value a settings row.
3. Set the number of periods (12 for monthly instalments), the unit and the start date. Only day and month of the
   start date are used.
4. For the following season create the next price set, synchronise again and choose the successor of each price
   field value.
5. Create memberships with a payment plan. The instalment amount is the yearly price divided by the periods.
6. At the end of the season open the contact tab "Anteil Übersicht" and press "Solawi Verlängerung".
7. After a price change run Itemmanager Maintenance to bring the open instalments to the new price.

![Settings](doc/img/einstellungen-preisset.jpg)

## Permissions

| Page | Permission |
|---|---|
| Settings, options, maintenance, SEPA assignment for all members, AI assistant | administer CiviCRM (booking additionally needs edit contributions) |
| Contact tab | access CiviCRM, and access to the contact |
| Renewal, update items, future scan | edit contributions, and the right to edit the contact |
| SEPA assignment of one contact | access CiviContribute to read, edit contributions to book |
| Edit and cancel line items | edit memberships |

The extension also declares `add line item`, `edit line item` and `cancel line item`. They are not checked yet.

## AI assistant and privacy

The assistant is switched off until an API key is saved under Itemmanager Options. It talks to a chat completion
service with the DeepSeek interface (address and model can be changed).

* Only ids, dates, amounts and states are sent. Names, IBAN, BIC and mandate references are never sent.
  The model refers to a contact by id and the page inserts the name.
* Whatever the user types is sent as it is, so no names should be typed. The chat says so.
* The assistant cannot book. It can list the analysed contacts, read the figures of one contact and propose a
  link. Every proposal is checked by the server and booked only after a person confirms it.
* The key stays on the server and is never shown in the form.

![AI proposals](doc/img/ki-vorschlaege.jpg)

The user interface of the assistant is in English; the rest of the extension has a German translation.

## Known limitations

The full list with details is in [doc/de/10-bekannte-einschraenkungen.md](doc/de/10-bekannte-einschraenkungen.md).
The most important ones:

* Maintenance and future scan have no status filter: they also offer and change instalments that are already
  completed or in progress, including the payment booking.
* A price change by maintenance does not update the Membership Extras subscription lines.
* Renewal: with a period exception the number of instalments comes from the period, not from the exception;
  a plan with two memberships is offered twice; the membership start date is overwritten; a negative quantity is
  accepted.
* The contact tab shows the booked period wrongly ("Apr to Sep" for a full year).
* With tax on the financial type the future scan reports line items it does not repair.

## Development and tests

* Scaffolding: civix 24.09.1. PHP classes under `CRM/Itemmanager`, API 4 entities `ItemmanagerPeriods` and
  `ItemmanagerSettings`, templates under `templates/`, scripts under `js/`.
* PHPUnit suites are in `tests/phpunit`. They need a CiviCRM test site with Membership Extras and CiviSEPA.
* End to end tests (Playwright against Joomla and CiviCRM in Docker) are kept in the separate repository
  [csa_e2e](https://github.com/SOLAWI-GEBERT/csa_e2e). The screenshots in this documentation come from those
  test runs and show fictional contacts.
* Technical reference (routes, tables, services): [doc/de/09-technik.md](doc/de/09-technik.md).

## Credits

The line item add, edit and cancel features are based on the
[Line Item Editor](https://lab.civicrm.org/extensions/lineitemedit) extension (`biz.jmaconsulting.lineitemedit`)
by Monish Deb, Joe Murray and JMA Consulting, licensed under AGPL-3.0.

The renewal logic builds on [Membership Extras](https://civicrm.org/extensions/membership-extras) by Compucorp.

## License

[AGPL-3.0](LICENSE.txt)
