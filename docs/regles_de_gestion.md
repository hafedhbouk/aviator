# Règles de gestion — mise en œuvre et tests

Pour : le responsable technique et tout développeur qui reprend l'application.

Chaque règle de gestion du cahier des charges (RG-01 à RG-21) est contrôlée **côté serveur**, dans `app/Domain`, et couverte par au moins un test. Les écrans Filament ne font qu'appeler ces services. Le code et les tests citent la règle par son identifiant : `grep -rn "RG-07" app tests` retrouve tous les points de contrôle.

Le mécanisme des règles les plus sensibles est détaillé dans `docs/architecture.md` §6 et §8.

| Règle | Énoncé | Mise en œuvre (`app/`) | Tests principaux (`tests/`) |
| --- | --- | --- | --- |
| RG-01 | Pas de chevauchement sur un véhicule, délai de préparation compris | `Domain/Availability/BlockRegistry.php`, `Actions/SaveReservation.php`, `ReservationHold.php` | `Feature/Availability/BlockRegistryTest.php` |
| RG-02 | Robuste aux saisies simultanées | Verrou sur la ligne du véhicule (`Domain/Availability/AvailabilityQuery.php`, `BlockRegistry.php`) | `Feature/Concurrency/ReservationConcurrencyTest.php`, `ContractConcurrencyTest.php`, `ExtensionConcurrencyTest.php` (processus distincts) |
| RG-03 | Contrat issu d'une réservation confirmée ou d'une saisie comptoir contrôlée | `Domain/Rental/Actions/OpenContract.php` | `Feature/Rental/ContractTest.php` |
| RG-04 | Kilométrage au retour ≥ kilométrage au départ | `Domain/Rental/Actions/RecordInspection.php`, `RegisterReturn.php` | `Feature/Rental/InspectionTest.php`, `ContractReturnTest.php` |
| RG-05 | Une période d'un contrat n'est facturée qu'une fois | `Domain/Billing/ContractBilling/BillingPeriod.php`, `ContractBillingPlan.php`, `Actions/DraftContractInvoice.php` | `Feature/Billing/ContractInvoiceDraftTest.php`, `Feature/Concurrency/InvoiceDraftConcurrencyTest.php` |
| RG-06 | Facture émise jamais modifiée ni supprimée ; correction par avoir | `Domain/Billing/Actions/ValidateInvoice.php`, `CreateCreditNote.php`, `Exceptions/InvoiceLockedException.php` | `Feature/Billing/InvoiceValidationTest.php`, `InvoiceModelTest.php` |
| RG-07 | Numérotation continue, chronologique, sans trou | `Support/Sequences/` (allocateur verrouillé), `Domain/Billing/Actions/ValidateInvoice.php`, contrôle de clôture `Domain/AccountingExport/ClosingChecks.php` | `Feature/Concurrency/SequenceConcurrencyTest.php`, `Feature/Billing/InvoiceModelTest.php`, `CreditNoteTest.php` |
| RG-08 | Restitué + retenu ≤ caution reçue ; pas de double restitution | `Domain/Billing/Deposits/DepositDesk.php`, `Models/Deposit.php` | `Feature/Billing/DepositTest.php`, `Feature/Concurrency/DepositConcurrencyTest.php` |
| RG-09 | Retards facturés au-delà de la tolérance paramétrée | `Domain/Rental/ReturnCharges.php`, `Domain/Pricing/BillableDurationCalculator.php` | `Feature/Rental/ContractReturnTest.php` |
| RG-10 | Remise au-delà du seuil soumise au super admin | `Domain/Approvals/Actions/RequestApproval.php`, `Domain/Pricing/QuoteCalculator.php` | `Feature/Approvals/ApprovalTest.php`, `MobileApprovalTest.php` |
| RG-11 | Documents validés annulés, jamais supprimés | `Domain/Rental/Actions/CancelContract.php`, `Domain/Billing/Payments/CancelPayment.php`, `Domain/Availability/Actions/CloseReservation.php` | `Feature/Billing/PaymentTest.php`, `Feature/Rental/ContractClosingTest.php` |
| RG-12 | Période exportée clôturée non modifiable | `Domain/Billing/ClosedPeriodGuard.php`, `Domain/AccountingExport/Actions/ClosePeriod.php` | `Feature/AccountingExport/PeriodClosingTest.php` |
| RG-13 | Utilisateur d'agence limité à son agence | `Support/Agency/` (`AgencyScope`, agence courante), policies de `app/Policies/` | `Feature/Agency/AgencyScopeTest.php`, matrices `Feature/Rights/Phase4AccessMatrixTest.php` à `Phase9AccessMatrixTest.php` et `Feature/AccountingExport/Phase8RightsMatrixTest.php` |
| RG-14 | Carnet complet et exports clients réservés au super admin | `Domain/Crm/AddressBook.php`, `Support/Privacy/CustomerDataAccess.php` | `Feature/Crm/AddressBookTest.php`, `CustomerLeakAuditTest.php`, `Arch/GeneralArchitectureTest.php` |
| RG-15 | Client sur liste noire : ni réservation ni contrat sans dérogation | `Domain/Availability/Actions/SaveReservation.php`, `Domain/Rental/Actions/OpenContract.php`, `Domain/Approvals/ApprovalEffects.php` | `Feature/Crm/RecommendationTest.php`, `Feature/Approvals/ApprovalTest.php` |
| RG-16 | Recommandations en ajout seul | `Domain/Crm/Actions/AddRecommendation.php`, `RecommendationHistory.php` | `Feature/Crm/RecommendationTest.php` |
| RG-17 | Une charge de véhicule rattachée à un seul mois, comptée une fois | `Domain/Expenses/Actions/RecordExpense.php`, `Domain/AccountingExport/Journals/ExpensesJournal.php` | `Feature/Expenses/ExpenseTest.php`, `Feature/Fleet/VehicleFinancingTest.php` |
| RG-18 | Réservation en ligne = mêmes services qu'au comptoir | `Domain/CustomerPortal/Booking/OnlineBooking.php` (recherche et devis), `Domain/Availability/Actions/SaveReservation.php` (`createOnline`, `changeOnline`), `Domain/Availability/ReservationRules.php` : mêmes disponibilité, règles de période et tarification qu'au comptoir | `Feature/Client/OnlineSearchTest.php`, `Feature/Concurrency/OnlineReservationConcurrencyTest.php` |
| RG-19 | Un client ne voit que ses données | `Domain/CustomerPortal/CustomerPortal.php` (`owned`), `Domain/CustomerPortal/CustomerOwned.php` : toute lecture limitée à la fiche du compte connecté ; adresses par identifiant non devinable | `Arch/CustomerPortalTest.php`, `Feature/Client/ClientSecurityTest.php`, `Feature/Client/MyRentalsTest.php`, `Feature/Client/MyBillingTest.php` |
| RG-20 | Push uniquement aux appareils du destinataire, sans donnée sensible | `Domain/Approvals/ApprovalNotifier.php`, `app/Notifications/` (`PUSH_TITLE`, `PUSH_BODY` génériques) ; clients : `app/Notifications/Client/` (`TEXTS` génériques) | `Arch/PushTextTest.php`, `Feature/Approvals/ApprovalTest.php`, `Feature/Client/CustomerNotificationsTest.php` |
| RG-21 | Réservation en ligne en attente expirée après délai | `Domain/CustomerPortal/Booking/PlaceOnlineReservation.php` (échéance, au plus tard le départ), `Domain/Availability/Actions/CloseReservation.php` (`expireDue`) | `Feature/Client/OnlineBookingTest.php` |
