
function useClientAuthorization({
  estAdministrateur,
  estGestionnaire,
  compteConnecte,
  clients,
}) {
  function autoriserModificationClient(clientId) {
    if (estAdministrateur) {
      alert(
        "L'Administrateur peut consulter les dossiers, mais ne peut pas modifier les opérations commerciales."
      );
      return false;
    }

    if (!estGestionnaire || !compteConnecte) {
      alert("Accès non autorisé.");
      return false;
    }

    const clientAutorise = clients.some(
      (client) =>
        client.id === clientId &&
        client.gestionnaireId === compteConnecte.id
    );

    if (!clientAutorise) {
      alert("Vous n'avez pas accès à ce client.");
      return false;
    }

    return true;
  }

  return { autoriserModificationClient };
}

export default useClientAuthorization;
