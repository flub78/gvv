## Les défauts de GVV

Je garde ce fichier pour l'historique et l’honnêteté, mais la plupart des points faibles de GVV ont été corrigés. 

### GVV n'était pas multi organisation

Cela a été une faiblesse pendant longtemps, mais en décembre 2026, GVV a été adapté pour qu'un seul déploiement puisse servir plusieurs clubs. Cela permet de mutualiser les coûts d'hébergement et de maintenance. Cela permet surtout à plusieurs club de bénéficier rapidement des mises à jour. L'expérience nous a montré que les clubs avaient souvent plusieurs mois, voir années de retard sur les mises à jour. Cela a été un problème pour la sécurité.

Chaque club garde sa propre instance de base de données et sa propre arborescence de fichier qu'il peut sauvegarder et restaurer sans se synchroniser avec les autres clubs. Et les déploiements indépendants sont toujours possibles. 


### La facturation est configurée avec un module PHP. 
Les trésoriers des associations de vol en planeur ont une imagination sans limite quand il s'agit d'inventer des méthodes de facturation. Sur les six ou sept clubs qui emploient GVV, il n'y en a pas deux qui facturent de la même façon.

Pour prendre en compte cette diversité, j'ai considéré que la façon la plus simple est que chaque club fournisse son module de facturation en PHP. L'avantage est que cela permet de satisfaire les désirs les plus fous des trésoriers et cela permet d'éviter un système de configuration qui peux rapidement devenir complexe. Le module de facturation est relativement simple. Il est possible de s'inspirer des modules existants, néanmoins le développement
d'un module PHP même simple reste un exercise hors d'atteinte pour tous les clubs qui ne disposent pas d'un informaticien. 

Un PRD a été écrit pour décrire une solution. Il pourrait être implémenté début 2027.

### La couverture de tests

Elle a longtemps été insuffisante. En décembre 2026 avec plus de 2600 tests phpunit et 1000 tests playwright, on peut dire que la couverture de test est devenue un point fort du projet.

### On n'est plus sur php 7.4

Cela a été longtemps un problème mais GVV tourne maintenant sur php 8.4. 

Il tourne sur CodeIgniter 2.x, qui est une très vieille version de ce framework. Mais le bénéfice/risque d'une migration vers CodeIgniter 4.x est très défavorable. Il faudrait réécrire une grande partie du code et il n'y a pas de gain fonctionnel. Le projet est donc bloqué sur CodeIgniter 2.x pour le moment.
