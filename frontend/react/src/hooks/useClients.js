import { apiRequest } from "../services/api";

function useClients({
  estGestionnaire,
  estAdministrateur,
  compteConnecte,
  clients,
  devis,
  factures,
  paiements,
  gestionnaires,
  setClients,
}) {
  // AJOUTER UN CLIENT
  async function ajouterClient(client) {
    if (!estGestionnaire || !compteConnecte) {
      alert("Seul un gestionnaire peut ajouter un client.");
      return;
    }

    try {
      const response = await apiRequest("/clients", {
        method: "POST",
        body: JSON.stringify({
          nom: client.nom,
          prenom: client.prenom,
          entreprise: client.entreprise || null,
          email: client.email || null,
          telephone: client.telephone || null,
          adresse: client.adresse || null,
        }),
      });

      const nouveauClient = {
        ...response.data,
        gestionnaireId: response.data.user_id,
      };

      setClients((anciensClients) => [
        ...anciensClients,
        nouveauClient,
      ]);

      alert("Client ajouté avec succès.");
    } catch (error) {
      alert(error.message);
    }
  }

// MODIFIER UN CLIENT
async function modifierClient(id, donnees) {
  if (!estGestionnaire || !compteConnecte) {
    alert(
      "Seul un gestionnaire peut modifier les informations d'un client."
    );
    return;
  }

  const clientExiste = clients.some(
    (client) =>
      Number(client.id) === Number(id) &&
      Number(client.gestionnaireId) === Number(compteConnecte.id)
  );

  if (!clientExiste) {
    alert("Vous ne pouvez pas modifier ce client.");
    return;
  }

  try {
    const response = await apiRequest(`/clients/${id}`, {
      method: "PUT",
      body: JSON.stringify({
        nom: donnees.nom,
        prenom: donnees.prenom,
        entreprise: donnees.entreprise || null,
        email: donnees.email || null,
        telephone: donnees.telephone || null,
        adresse: donnees.adresse || null,
      }),
    });

    const clientModifie = response.data;

    setClients((anciensClients) =>
      anciensClients.map((client) =>
        Number(client.id) === Number(id)
          ? {
              ...client,
              ...clientModifie,
              gestionnaireId:
                clientModifie.user_id ?? client.gestionnaireId,
            }
          : client
      )
    );

    alert("Client modifié avec succès.");
  } catch (error) {
    alert(error.message);
  }
}


// SUPPRIMER UN CLIENT
async function supprimerClient(id) {
  if (!estGestionnaire || !compteConnecte) {
    alert("Seul un gestionnaire peut supprimer un client.");
    return;
  }

  const clientExiste = clients.some(
    (client) =>
      client.id === id &&
      client.gestionnaireId === compteConnecte.id
  );

  if (!clientExiste) {
    alert("Client introuvable ou non autorisé.");
    return;
  }

  const clientUtilise =
    devis.some((item) => item.clientId === id) ||
    factures.some((facture) => facture.clientId === id) ||
    paiements.some((paiement) => {
      const facture = factures.find(
        (item) => item.id === paiement.factureId
      );

      return facture?.clientId === id;
    });

  if (clientUtilise) {
    alert(
      "Impossible de supprimer ce client : il possède un devis, une facture ou un paiement associé."
    );
    return;
  }

  const confirmation = window.confirm(
    "Voulez-vous vraiment supprimer ce client ?"
  );

  if (!confirmation) return;

  try {
    await apiRequest(`/clients/${id}`, {
      method: "DELETE",
    });

    setClients((anciensClients) =>
      anciensClients.filter((client) => client.id !== id)
    );

    alert("Client supprimé avec succès.");
  } catch (error) {
    alert(error.message);
  }
}

// ATTRIBUER UN CLIENT
async function attribuerClient(clientId, nouvelGestionnaireId) {
  if (!estAdministrateur) {
    alert("Accès non autorisé.");
    return;
  }

  const gestionnaireExiste = gestionnaires.some(
    (gestionnaire) =>
      Number(gestionnaire.id) === Number(nouvelGestionnaireId) &&
      gestionnaire.role === "gestionnaire"
  );

  if (!gestionnaireExiste) {
    alert("Gestionnaire introuvable.");
    return;
  }

  try {
    await apiRequest(`/clients/${clientId}`, {
      method: "PUT",
      body: JSON.stringify({
        user_id: Number(nouvelGestionnaireId),
      }),
    });

    setClients((anciensClients) =>
      anciensClients.map((client) =>
        Number(client.id) === Number(clientId)
          ? {
              ...client,
              gestionnaireId: Number(nouvelGestionnaireId),
            }
          : client
      )
    );

    alert("Le client a été transféré avec succès.");
  } catch (error) {
    alert(error.message);
  }
}

  return {
    ajouterClient,
    modifierClient,
    supprimerClient,
    attribuerClient,
  };
}

export default useClients;