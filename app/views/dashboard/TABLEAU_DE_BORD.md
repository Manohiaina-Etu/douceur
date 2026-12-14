# Étape 6 — Tableau de bord Douceur

## Fonctions livrées
- Commandes créées aujourd’hui (indicateur indépendant de la période choisie).
- Chiffre d’affaires de la période, hors commandes annulées.
- Nombre de commandes en attente sur la période.
- Filtre : aujourd’hui, 7 jours, 30 jours, 90 jours ou dates personnalisées.
- Histogramme vertical de l’évolution quotidienne du chiffre d’affaires.
- Périmètre : toutes les commandes pour manager/admin ; commandes de l’utilisateur connecté pour un compte standard.
- Alerte de stock bas pour chaque produit actif avec 5 unités ou moins en stock ; le seuil est fixe car aucun seuil individuel n’est enregistré.
- Alerte de commande en retard lorsque l’heure de retrait est dépassée et que le statut n’est ni « livrée », ni « annulée », ni « brouillon ». Le périmètre des commandes suit le rôle de l’utilisateur.
- Liens vers les listes filtrées des produits à stock bas et des commandes en retard.

## Type de graphique choisi et justification
**Histogramme vertical (barres) du chiffre d’affaires quotidien.** Les dates sont des catégories discrètes et chaque barre représente le montant cumulé d’une journée. Ce graphique permet de comparer rapidement les journées, de repérer les pics et les baisses d’activité. Les jours sans commande ne sont pas affichés, afin de ne pas fabriquer de données absentes.

## Requête SQL principale du tableau de bord
Cette requête calcule les trois indicateurs agrégés de la période. Les deux paramètres `:start_datetime` et `:end_datetime` sont remplacés par le début et la fin de la période sélectionnée. Pour un compte standard, ajouter `AND user_id = :user_id`.

```sql
SELECT
    COUNT(*) AS order_count,
    COALESCE(SUM(CASE
        WHEN status <> 'annulee' THEN total_amount
        ELSE 0
    END), 0) AS revenue,
    SUM(CASE
        WHEN status = 'en_attente' THEN 1
        ELSE 0
    END) AS pending_count
FROM orders
WHERE created_at >= :start_datetime
  AND created_at <= :end_datetime;
```

Requête de l’histogramme :

```sql
SELECT
    DATE(created_at) AS day,
    COUNT(*) AS order_count,
    COALESCE(SUM(CASE
        WHEN status <> 'annulee' THEN total_amount
        ELSE 0
    END), 0) AS revenue
FROM orders
WHERE created_at >= :start_datetime
  AND created_at <= :end_datetime
GROUP BY DATE(created_at)
ORDER BY DATE(created_at) ASC;
```

Requêtes des alertes (agrégées côté base de données) :

```sql
SELECT COUNT(*) AS low_stock_count
FROM products
WHERE deleted_at IS NULL
  AND stock_qty <= 5;
```

```sql
SELECT COUNT(*) AS overdue_order_count
FROM orders
WHERE pickup_date < :now
  AND status NOT IN ('livree', 'annulee', 'draft');
```

Pour un compte standard, la requête des commandes en retard ajoute `AND user_id = :user_id`. La même condition est appliquée à la liste accessible depuis l’alerte.

## Cohérence des totaux avec la liste des commandes
Le tableau de bord et la liste utilisent la même source de vérité : `orders.total_amount`. Le chiffre d’affaires exclut les commandes annulées ; il ne recalcule pas les lignes à part. Le nombre de commandes compte tous les statuts, tandis que les commandes en attente ne comptent que `status = 'en_attente'`. Le KPI « commandes du jour » est calculé sur la date de création du jour courant, indépendamment du filtre de période.

## Fichiers concernés
- `app/Model/Dashboard.php` : requêtes d'agrégation, évolution et comptage des alertes.
- `app/Controller/DashboardController.php` : période, périmètre utilisateur et données de vue.
- `app/views/dashboard/index.twig` : indicateurs, alertes, filtre et histogramme.
- `app/Model/Product.php` et `app/Controller/ProductController.php` : filtre de stock bas pour le lien de l’alerte.
- `app/Model/Order.php` et `app/Controller/OrderController.php` : filtre de commandes en retard pour le lien de l’alerte.
- `app/config/routes.php` : route `/dashboard`.
- `app/views/layout.twig` : lien de navigation.

Aucune migration n’est nécessaire : le tableau de bord exploite les tables `orders` et `users` déjà existantes.

## Tests ajoutés
Le fichier `tests/Unit/DashboardModelTest.php` vérifie l’exclusion des commandes annulées du chiffre d’affaires et le cloisonnement des données selon le rôle.
