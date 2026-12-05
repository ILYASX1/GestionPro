import { useEffect, useState } from "react";
import useSession from "./hooks/useSession";
import { migrerComptes } from "./utils/comptes";
import useAppData from "./hooks/useAppData";
import useNotifications from "./hooks/useNotifications";
import usePermissions from "./hooks/usePermissions";
import useGestionnaires from "./hooks/useGestionnaires";
import useClients from "./hooks/useClients";
import useDevis from "./hooks/useDevis";
import useFactures from "./hooks/useFactures";
import usePaiements from "./hooks/usePaiements";
import useRelances from "./hooks/useRelances";
import useProduits from "./hooks/useProduits";
import useClientAuthorization from "./hooks/useClientAuthorization";

import Menu from "./components/Menu";
import Connexion from "./pages/Connexion";
import Inscription from "./pages/Inscription";
import MonCompte from "./pages/MonCompte";


import Accueil from "./pages/Accueil";
import Clients from "./pages/Clients";
import Produits from "./pages/Produits";
import Factures from "./pages/Factures";
import Devis from "./pages/Devis";
import Paiements from "./pages/Paiements";
import Relances from "./pages/Relances";
import Administrateurs from "./pages/Administrateurs";

import "./App.css";

const CLE_COMPTES = "gestionpro_comptes";

function App() {
  const [pageActive, setPageActive] = useState("Accueil");

  const [clients, setClients] = useState([]);
  const [factures, setFactures] = useState([]);
  const [devis, setDevis] = useState([]);
  const [paiements, setPaiements] = useState([]);
  const [relances, setRelances] = useState([]);
  const [produits, setProduits] = useState([]);
  const [gestionnaires, setGestionnaires] = useState([]);

  const [pageAuth, setPageAuth] = useState("Connexion");
  const [utilisateurConnecte, setUtilisateurConnecte] = useState(null);
  const [verificationSession, setVerificationSession] = useState(true);

  const [comptes] = useState(() => {
    try {
      const comptesStockes = JSON.parse(
        localStorage.getItem(CLE_COMPTES) || "[]"
      );

      return migrerComptes(comptesStockes);
    } catch {
      return [];
    }
  });

  // NOTIFICATIONS
  const [notifications, setNotifications] = useState([]);
  const [toast, setToast] = useState(null);
  
  const {
  ajouterNotification,
  marquerCommeLue,
  marquerToutesCommeLues,
} = useNotifications({
  factures,
  paiements,
  setNotifications,
  toast,
  setToast,
});

  useAppData({
  utilisateurConnecte,
  setClients,
  setFactures,
  setDevis,
  setPaiements,
  setRelances,
  setProduits,
  setGestionnaires,
  setNotifications,
  });

  const {
    inscrire,
    connecter,
    deconnecter,
    modifierMonCompte: modifierMonCompteSession,
  } = useSession({
    setUtilisateurConnecte,
    setVerificationSession,
    setPageAuth,
    setPageActive,
    setToast,
  });

  function modifierMonCompte(donnees) {
    return modifierMonCompteSession(donnees, utilisateurConnecte);
  }

  useEffect(() => {
    if (!toast) return;

    const minuteur = setTimeout(() => {
      setToast(null);
    }, 3500);

    return () => clearTimeout(minuteur);
  }, [toast]);

  // SAUVEGARDE DES COMPTES
  useEffect(() => {
    localStorage.setItem(
      CLE_COMPTES,
      JSON.stringify(comptes)
    );
  }, [comptes]);

  const administrateurExiste = comptes.some(
    (compte) => compte.role === "administrateur"
  );

  const {
    compteConnecte,
    estAdministrateur,
    estGestionnaire,
  } = usePermissions(utilisateurConnecte);

  const {
  autoriserModificationClient,
} = useClientAuthorization({
  estAdministrateur,
  estGestionnaire,
  compteConnecte,
  clients,
});

  // GESTION DES PRODUITS
const {
  ajouterProduit,
  modifierProduit,
  supprimerProduit,
} = useProduits({
  estAdministrateur,
  setProduits,
});

  const {
    ajouterAdministrateur,
    modifierAdministrateur,
    supprimerAdministrateur,
  } = useGestionnaires({
    estAdministrateur,
    setGestionnaires,
  });

const {
  ajouterClient,
  modifierClient,
  supprimerClient,
  attribuerClient,
} = useClients({
  estGestionnaire,
  estAdministrateur,
  compteConnecte,
  clients,
  devis,
  factures,
  paiements,
  gestionnaires,
  setClients,
});

  // DONNÉES VISIBLES SELON LE RÔLE
  const clientsVisibles = estAdministrateur
    ? clients
    : clients.filter(
        (client) =>
          estGestionnaire &&
          client.gestionnaireId === compteConnecte?.id
      );

  const idsClientsVisibles = clientsVisibles.map(
    (client) => client.id
  );

  const devisVisibles = devis.filter(
    (item) => idsClientsVisibles.includes(item.clientId)
  );

  const facturesVisibles = factures.filter(
    (facture) => idsClientsVisibles.includes(facture.clientId)
  );

  // RELANCES VISIBLES SELON LE RÔLE
const relancesVisibles = relances.filter((relance) =>
  facturesVisibles.some(
    (facture) =>
      String(facture.id) === String(relance.factureId)
  )
);

  const paiementsVisibles = paiements.filter((paiement) => {
    const facture = factures.find(
      (item) => String(item.id) === String(paiement.factureId)
    );

    return (
      facture &&
      idsClientsVisibles.includes(facture.clientId)
    );
  });

  const notificationsVisibles = notifications.filter(
    (notification) =>
      estAdministrateur ||
      idsClientsVisibles.includes(notification.clientId)
  );

  const nombreNotificationsNonLues = notificationsVisibles.filter(
    (notification) => !notification.lue
  ).length;

  // GESTION DES RELANCES
const {
  ajouterRelance,
  modifierRelance,
  supprimerRelance,
} = useRelances({
  relances,
  factures,
  setRelances,
  autoriserModificationClient,
});

  // GESTION DES PAIEMENTS
  const {
    ajouterPaiement,
    modifierPaiement,
    supprimerPaiement,
  } = usePaiements({
    paiements,
    factures,
    setPaiements,
    setFactures,
    autoriserModificationClient,
    ajouterNotification,
  });

    // GESTION DES FACTURES
  const {
    ajouterFacture,
    modifierFacture,
    changerStatutFacture,
  } = useFactures({
    factures,
    setFactures,
    autoriserModificationClient,
    ajouterNotification,
  });

    // GESTION DES DEVIS
  const {
    ajouterDevis,
    changerStatutDevis,
    modifierDevis,
    supprimerDevis,
    convertirDevisEnFacture,
  } = useDevis({
    devis,
    setDevis,
    setFactures,
    autoriserModificationClient,
    ajouterNotification,
  });

    // AFFICHAGE DES PAGES
  function afficherPage() {
    switch (pageActive) {
      case "Accueil":
        return (
          <Accueil
            clients={clientsVisibles}
            factures={facturesVisibles}
            devis={devisVisibles}
            paiements={paiementsVisibles}
          />
        );

      case "Clients":
        return (
          <Clients
            clients={clientsVisibles}
            ajouterClient={ajouterClient}
            modifierClient={modifierClient}
            supprimerClient={supprimerClient}
            comptes={gestionnaires}
            utilisateur={utilisateurConnecte}
            attribuerClient={attribuerClient}
          />
        );

      case "Produits":
        return (
          <Produits
            produits={produits}
            utilisateur={utilisateurConnecte}
            ajouterProduit={ajouterProduit}
            modifierProduit={modifierProduit}
            supprimerProduit={supprimerProduit}
          />
        );

      case "Devis":
        return (
          <Devis
            devis={devisVisibles}
            clients={clientsVisibles}
            produits={produits}
            ajouterDevis={ajouterDevis}
            changerStatutDevis={changerStatutDevis}
            modifierDevis={modifierDevis}
            supprimerDevis={supprimerDevis}
            convertirDevisEnFacture={convertirDevisEnFacture}
            lectureSeule={estAdministrateur}
          />
        );

      case "Factures":
        return (
          <Factures
            factures={facturesVisibles}
            clients={clientsVisibles}
            produits={produits}
            ajouterFacture={ajouterFacture}
            modifierFacture={modifierFacture}
            changerStatutFacture={changerStatutFacture}
            lectureSeule={estAdministrateur}
          />
        );

      case "Paiements":
        return (
          <Paiements
            paiements={paiementsVisibles}
            factures={facturesVisibles}
            clients={clientsVisibles}
            ajouterPaiement={ajouterPaiement}
            modifierPaiement={modifierPaiement}
            supprimerPaiement={supprimerPaiement}
            lectureSeule={estAdministrateur}
          />
        );

      case "Relances":
        return (
          <Relances
            factures={facturesVisibles}
            clients={clientsVisibles}
            paiements={paiementsVisibles}
            lectureSeule={estAdministrateur}
            onAjouterRelance={ajouterRelance}
            onModifierRelance={modifierRelance}
            onSupprimerRelance={supprimerRelance}
            relances={relancesVisibles}
          />
        );

      case "Administrateurs":
        if (!estAdministrateur) {
          return <h1>Accès non autorisé</h1>;
        }

      return (
        <Administrateurs
          gestionnaires={gestionnaires}
          clients={clients}
          ajouterAdministrateur={ajouterAdministrateur}
          modifierAdministrateur={modifierAdministrateur}
          supprimerAdministrateur={supprimerAdministrateur}
        />
      );

      case "MonCompte":
        return (
          <MonCompte
            utilisateur={utilisateurConnecte}
            modifierCompte={modifierMonCompte}
            retour={() => setPageActive("Accueil")}
          />
        );

      default:
        return <h1>{pageActive}</h1>;
    }
  }

  // CONNEXION ET INSCRIPTION
      if (verificationSession) {
      return (
        <div className="application">
          <main className="contenu">
            <p>Vérification de votre session...</p>
          </main>
        </div>
      );
    }

    if (!utilisateurConnecte) {
    return (
      <div className="application">
        <main className="contenu">
          {pageAuth === "Connexion" ? (
            <Connexion
              connecter={connecter}
              allerInscription={() =>
                setPageAuth("Inscription")
              }
              inscriptionDisponible={!administrateurExiste}
            />
          ) : (
            <Inscription
              inscrire={inscrire}
              allerConnexion={() =>
                setPageAuth("Connexion")
              }
            />
          )}
        </main>

        <footer className="pied-page">
          GestionPro — Application de suivi des factures et des devis
        </footer>
      </div>
    );
  }

    // APPLICATION PRINCIPALE
  return (
    <div className="application">
      {toast && (
        <div className="notification-toast" role="status">
          <span>{toast.message}</span>
          <button
            type="button"
            onClick={() => setToast(null)}
            aria-label="Fermer la notification"
          >
            ×
          </button>
        </div>
      )}

      <Menu
        pageActive={pageActive}
        changerPage={setPageActive}
        utilisateur={utilisateurConnecte}
        ouvrirMonCompte={() => setPageActive("MonCompte")}
        deconnecter={deconnecter}
        notifications={notificationsVisibles}
        nombreNotificationsNonLues={nombreNotificationsNonLues}
        marquerCommeLue={marquerCommeLue}
        marquerToutesCommeLues={marquerToutesCommeLues}
      />

      <main className="contenu">
        <div key={pageActive} className="page-transition">
          {afficherPage()}
        </div>
      </main>

      <footer className="pied-page">
        GestionPro — Application de suivi des factures et des devis
      </footer>
    </div>
  );
}

export default App;