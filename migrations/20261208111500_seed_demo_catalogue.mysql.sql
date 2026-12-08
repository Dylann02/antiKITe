INSERT INTO `categorie` (`libelle`)
SELECT 'Horlogerie'
WHERE NOT EXISTS (SELECT 1 FROM `categorie` WHERE `libelle` = 'Horlogerie');

INSERT INTO `categorie` (`libelle`)
SELECT 'Céramique'
WHERE NOT EXISTS (SELECT 1 FROM `categorie` WHERE `libelle` = 'Céramique');

INSERT INTO `categorie` (`libelle`)
SELECT 'Luminaires'
WHERE NOT EXISTS (SELECT 1 FROM `categorie` WHERE `libelle` = 'Luminaires');

INSERT INTO `categorie` (`libelle`)
SELECT 'Miroirs'
WHERE NOT EXISTS (SELECT 1 FROM `categorie` WHERE `libelle` = 'Miroirs');

INSERT INTO `categorie` (`libelle`)
SELECT 'Argenterie'
WHERE NOT EXISTS (SELECT 1 FROM `categorie` WHERE `libelle` = 'Argenterie');

INSERT INTO `categorie` (`libelle`)
SELECT 'Mobilier'
WHERE NOT EXISTS (SELECT 1 FROM `categorie` WHERE `libelle` = 'Mobilier');

INSERT INTO `categorie` (`libelle`)
SELECT 'Curiosités'
WHERE NOT EXISTS (SELECT 1 FROM `categorie` WHERE `libelle` = 'Curiosités');

INSERT INTO `produit` (`nom`, `description`, `image`, `prix`, `stock`, `epoque`, `etat`, `categorie_id`, `actif`, `created_by`)
SELECT 'Pendule cartel Louis XV', NULL, NULL, 1850.00, 1, 'XVIIIe', 'Bon état', `categorie`.`id`, TRUE, `users`.`id`
FROM `categorie`
INNER JOIN `role` ON `role`.`libelle` = 'admin'
INNER JOIN `users` ON `users`.`role_id` = `role`.`id`
WHERE `categorie`.`libelle` = 'Horlogerie'
  AND NOT EXISTS (SELECT 1 FROM `produit` WHERE `nom` = 'Pendule cartel Louis XV');

INSERT INTO `produit` (`nom`, `description`, `image`, `prix`, `stock`, `epoque`, `etat`, `categorie_id`, `actif`, `created_by`)
SELECT 'Vase couvert Sèvres bleu cobalt', NULL, NULL, 1290.00, 1, 'XIXe', 'Très bon état', `categorie`.`id`, TRUE, `users`.`id`
FROM `categorie`
INNER JOIN `role` ON `role`.`libelle` = 'admin'
INNER JOIN `users` ON `users`.`role_id` = `role`.`id`
WHERE `categorie`.`libelle` = 'Céramique'
  AND NOT EXISTS (SELECT 1 FROM `produit` WHERE `nom` = 'Vase couvert Sèvres bleu cobalt');

INSERT INTO `produit` (`nom`, `description`, `image`, `prix`, `stock`, `epoque`, `etat`, `categorie_id`, `actif`, `created_by`)
SELECT 'Lampe de bureau Art Déco', NULL, NULL, 640.00, 2, '1925', 'Très bon état', `categorie`.`id`, TRUE, `users`.`id`
FROM `categorie`
INNER JOIN `role` ON `role`.`libelle` = 'admin'
INNER JOIN `users` ON `users`.`role_id` = `role`.`id`
WHERE `categorie`.`libelle` = 'Luminaires'
  AND NOT EXISTS (SELECT 1 FROM `produit` WHERE `nom` = 'Lampe de bureau Art Déco');

INSERT INTO `produit` (`nom`, `description`, `image`, `prix`, `stock`, `epoque`, `etat`, `categorie_id`, `actif`, `created_by`)
SELECT 'Miroir Empire bois doré', NULL, NULL, 920.00, 1, 'Empire', 'État d’usage', `categorie`.`id`, TRUE, `users`.`id`
FROM `categorie`
INNER JOIN `role` ON `role`.`libelle` = 'admin'
INNER JOIN `users` ON `users`.`role_id` = `role`.`id`
WHERE `categorie`.`libelle` = 'Miroirs'
  AND NOT EXISTS (SELECT 1 FROM `produit` WHERE `nom` = 'Miroir Empire bois doré');

INSERT INTO `produit` (`nom`, `description`, `image`, `prix`, `stock`, `epoque`, `etat`, `categorie_id`, `actif`, `created_by`)
SELECT 'Théière en argent massif', NULL, NULL, 780.00, 1, 'XIXe', 'Parfait état', `categorie`.`id`, TRUE, `users`.`id`
FROM `categorie`
INNER JOIN `role` ON `role`.`libelle` = 'admin'
INNER JOIN `users` ON `users`.`role_id` = `role`.`id`
WHERE `categorie`.`libelle` = 'Argenterie'
  AND NOT EXISTS (SELECT 1 FROM `produit` WHERE `nom` = 'Théière en argent massif');

INSERT INTO `produit` (`nom`, `description`, `image`, `prix`, `stock`, `epoque`, `etat`, `categorie_id`, `actif`, `created_by`)
SELECT 'Fauteuil médaillon Louis XVI', NULL, NULL, 1450.00, 2, 'XVIIIe', 'Restauré', `categorie`.`id`, TRUE, `users`.`id`
FROM `categorie`
INNER JOIN `role` ON `role`.`libelle` = 'admin'
INNER JOIN `users` ON `users`.`role_id` = `role`.`id`
WHERE `categorie`.`libelle` = 'Mobilier'
  AND NOT EXISTS (SELECT 1 FROM `produit` WHERE `nom` = 'Fauteuil médaillon Louis XVI');

INSERT INTO `produit` (`nom`, `description`, `image`, `prix`, `stock`, `epoque`, `etat`, `categorie_id`, `actif`, `created_by`)
SELECT 'Globe terrestre sur pied noyer', NULL, NULL, 1120.00, 1, 'XIXe', 'Bon état', `categorie`.`id`, TRUE, `users`.`id`
FROM `categorie`
INNER JOIN `role` ON `role`.`libelle` = 'admin'
INNER JOIN `users` ON `users`.`role_id` = `role`.`id`
WHERE `categorie`.`libelle` = 'Curiosités'
  AND NOT EXISTS (SELECT 1 FROM `produit` WHERE `nom` = 'Globe terrestre sur pied noyer');

INSERT INTO `produit` (`nom`, `description`, `image`, `prix`, `stock`, `epoque`, `etat`, `categorie_id`, `actif`, `created_by`)
SELECT 'Bougeoir en bronze patiné', NULL, NULL, 390.00, 3, 'XVIIIe', 'Patine d’origine', `categorie`.`id`, TRUE, `users`.`id`
FROM `categorie`
INNER JOIN `role` ON `role`.`libelle` = 'admin'
INNER JOIN `users` ON `users`.`role_id` = `role`.`id`
WHERE `categorie`.`libelle` = 'Luminaires'
  AND NOT EXISTS (SELECT 1 FROM `produit` WHERE `nom` = 'Bougeoir en bronze patiné');
