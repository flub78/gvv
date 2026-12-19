/**
 * Recherche dans le menu.
 *
 * Propose, au fil de la frappe, les entrées du menu et les cartes des
 * tableaux de bord accessibles à l'utilisateur. Les entrées du menu sont
 * lues dans la page ; les cartes viennent de welcome/recherche_menu,
 * chargées une fois par onglet et par contexte (utilisateur, section).
 */
(function () {
    'use strict';

    var MAX_RESULTATS = 15;

    function normaliser(texte) {
        return (texte || '').toLowerCase()
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/\s+/g, ' ').trim();
    }

    function nettoyer(texte) {
        return (texte || '').replace(/[»\u00bb]/g, '')
            .replace(/\s+/g, ' ').trim();
    }

    /** Entrées du menu présentes dans la page, avec leur chemin. */
    function entreesMenu(nav) {
        var res = [];
        nav.querySelectorAll('.dropdown-menu a.dropdown-item[href]')
            .forEach(function (lien) {
                var href = lien.getAttribute('href') || '';
                if (href === '' || href.charAt(0) === '#' ||
                    /^javascript:/i.test(href) || lien.hasAttribute('onclick')) {
                    return;
                }
                var chemin = [];
                var ul = lien.closest('ul.dropdown-menu');
                while (ul) {
                    var li = ul.parentElement && ul.parentElement.closest('li');
                    if (!li) break;
                    var parent = li.querySelector(':scope > a');
                    if (parent) chemin.unshift(nettoyer(parent.textContent));
                    ul = li.parentElement && li.parentElement.closest('ul.dropdown-menu');
                }
                res.push({
                    titre: nettoyer(lien.textContent),
                    chemin: chemin.join(' › '),
                    url: lien.href,
                    nouvel_onglet: lien.getAttribute('target') === '_blank'
                });
            });
        return res;
    }

    function init() {
        var boite = document.getElementById('menu-search');
        if (!boite) return;
        var champ = boite.querySelector('input');
        var liste = boite.querySelector('.menu-search-results');
        var nav = boite.closest('nav');
        var cle = 'gvv_menu_search_' + boite.dataset.cle;

        var menu = entreesMenu(nav);
        var cartes = null;      // null : pas encore chargées
        var etatCartes = '';    // '', 'chargement', 'erreur'
        var resultats = [];
        var actif = -1;

        try {
            var cache = sessionStorage.getItem(cle);
            if (cache) cartes = JSON.parse(cache);
        } catch (e) { cartes = null; }

        function chargerCartes() {
            if (cartes !== null || etatCartes === 'chargement') return;
            etatCartes = 'chargement';
            fetch(boite.dataset.url, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (r) {
                    if (!r.ok) throw new Error(r.status);
                    return r.json();
                })
                .then(function (data) {
                    cartes = data;
                    etatCartes = '';
                    try { sessionStorage.setItem(cle, JSON.stringify(data)); }
                    catch (e) { /* stockage plein : rechargé au besoin */ }
                    afficher();
                })
                .catch(function () {
                    etatCartes = 'erreur';
                    afficher();
                });
        }

        function candidats() {
            var vus = {};
            var tous = [];
            menu.concat(cartes || []).forEach(function (e) {
                var a = document.createElement('a');
                a.href = e.url;
                var url = a.href;
                if (vus[url]) return;
                vus[url] = true;
                tous.push({
                    titre: e.titre, chemin: e.chemin, url: url,
                    nouvel_onglet: e.nouvel_onglet,
                    texte: normaliser(e.titre + ' ' + e.chemin)
                });
            });
            return tous;
        }

        function message(texte, classe) {
            var li = document.createElement('li');
            li.className = 'dropdown-item-text small ' + (classe || 'text-muted');
            li.textContent = texte;
            liste.appendChild(li);
        }

        function afficher() {
            var mots = normaliser(champ.value).split(' ').filter(Boolean);
            liste.innerHTML = '';
            actif = -1;
            if (!mots.length) {
                resultats = [];
                liste.classList.remove('show');
                return;
            }
            var trouves = candidats().filter(function (e) {
                return mots.every(function (m) { return e.texte.indexOf(m) >= 0; });
            });
            resultats = trouves.slice(0, MAX_RESULTATS);

            resultats.forEach(function (e, i) {
                var li = document.createElement('li');
                var a = document.createElement('a');
                a.className = 'dropdown-item';
                a.href = e.url;
                if (e.nouvel_onglet) {
                    a.target = '_blank';
                    a.rel = 'noopener noreferrer';
                }
                a.dataset.index = i;
                var titre = document.createElement('div');
                titre.textContent = e.titre;
                a.appendChild(titre);
                if (e.chemin) {
                    var chemin = document.createElement('div');
                    chemin.className = 'small text-muted';
                    chemin.textContent = e.chemin;
                    a.appendChild(chemin);
                }
                li.appendChild(a);
                liste.appendChild(li);
            });

            if (etatCartes === 'chargement') {
                message(boite.dataset.loading);
            } else if (etatCartes === 'erreur') {
                message(boite.dataset.error, 'text-danger');
            } else if (!resultats.length) {
                message(boite.dataset.noResult);
            }
            if (trouves.length > resultats.length) {
                message(boite.dataset.more.replace('%d',
                    trouves.length - resultats.length));
            }
            liste.classList.add('show');
        }

        function selectionner(i) {
            var items = liste.querySelectorAll('a.dropdown-item');
            items.forEach(function (a) { a.classList.remove('active'); });
            if (!items.length) { actif = -1; return; }
            actif = (i + items.length) % items.length;
            items[actif].classList.add('active');
            items[actif].scrollIntoView({ block: 'nearest' });
        }

        function ouvrir(e) {
            if (e.nouvel_onglet) {
                window.open(e.url, '_blank', 'noopener');
            } else {
                window.location.href = e.url;
            }
        }

        champ.addEventListener('focus', chargerCartes);
        champ.addEventListener('input', function () {
            chargerCartes();
            afficher();
        });
        champ.addEventListener('keydown', function (ev) {
            if (ev.key === 'ArrowDown') {
                ev.preventDefault();
                selectionner(actif + 1);
            } else if (ev.key === 'ArrowUp') {
                ev.preventDefault();
                selectionner(actif - 1);
            } else if (ev.key === 'Enter') {
                ev.preventDefault();
                var choix = resultats[actif >= 0 ? actif : 0];
                if (choix) ouvrir(choix);
            } else if (ev.key === 'Escape') {
                champ.value = '';
                afficher();
            }
        });
        document.addEventListener('click', function (ev) {
            if (!boite.contains(ev.target)) liste.classList.remove('show');
        });
        champ.addEventListener('click', function () {
            if (champ.value.trim()) afficher();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
