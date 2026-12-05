function usePermissions(utilisateurConnecte) {
  const compteConnecte = utilisateurConnecte;

  const estAdministrateur =
    compteConnecte?.role === "administrateur";

  const estGestionnaire =
    compteConnecte?.role === "gestionnaire";

  return {
    compteConnecte,
    estAdministrateur,
    estGestionnaire,
  };
}

export default usePermissions;