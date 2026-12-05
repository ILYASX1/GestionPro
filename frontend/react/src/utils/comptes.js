function migrerComptes(comptesStockes) {
  if (!Array.isArray(comptesStockes)) {
    return [];
  }

  const comptesValides = comptesStockes.filter(
    (compte) => compte && typeof compte === "object"
  );

  const aDejaUnAdministrateur = comptesValides.some(
    (compte) =>
      compte.role === "super_admin" ||
      compte.role === "administrateur"
  );

  let indexPremierAdmin = -1;

  if (!aDejaUnAdministrateur) {
    indexPremierAdmin = comptesValides.findIndex(
      (compte) => compte.role === "admin"
    );
  }

  return comptesValides.map((compte, index) => {
    if (compte.role === "super_admin") {
      return { ...compte, role: "administrateur" };
    }

    if (compte.role === "admin") {
      return {
        ...compte,
        role:
          index === indexPremierAdmin
            ? "administrateur"
            : "gestionnaire",
      };
    }

    return compte;
  });
}

export { migrerComptes };