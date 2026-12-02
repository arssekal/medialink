<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Enum\EditionFormat;

final class DemoCatalogue
{
    /**
     * @return list<array{title: string, author: string, format: EditionFormat, description: string}>
     */
    public static function records(): array
    {
        $groups = [
            [EditionFormat::BOOK, 'Un titre important de la littérature française, présenté dans une édition de la collection MediaLink.', <<<'DATA'
Le Comte de Monte-Cristo|Alexandre Dumas
Les Trois Mousquetaires|Alexandre Dumas
Vingt ans après|Alexandre Dumas
Le Vicomte de Bragelonne|Alexandre Dumas
La Reine Margot|Alexandre Dumas
Le Collier de la reine|Alexandre Dumas
La Dame aux camélias|Alexandre Dumas fils
Les Misérables|Victor Hugo
Notre-Dame de Paris|Victor Hugo
Les Travailleurs de la mer|Victor Hugo
L'Homme qui rit|Victor Hugo
Quatrevingt-treize|Victor Hugo
Les Contemplations|Victor Hugo
La Légende des siècles|Victor Hugo
Le Dernier Jour d'un condamné|Victor Hugo
Germinal|Émile Zola
Au Bonheur des Dames|Émile Zola
L'Assommoir|Émile Zola
Nana|Émile Zola
La Bête humaine|Émile Zola
Thérèse Raquin|Émile Zola
Pot-Bouille|Émile Zola
La Curée|Émile Zola
Le Ventre de Paris|Émile Zola
Madame Bovary|Gustave Flaubert
L'Éducation sentimentale|Gustave Flaubert
Salammbô|Gustave Flaubert
Le Rouge et le Noir|Stendhal
La Chartreuse de Parme|Stendhal
La Peau de chagrin|Honoré de Balzac
Le Père Goriot|Honoré de Balzac
Eugénie Grandet|Honoré de Balzac
Illusions perdues|Honoré de Balzac
Le Colonel Chabert|Honoré de Balzac
Splendeurs et misères des courtisanes|Honoré de Balzac
La Cousine Bette|Honoré de Balzac
Le Lys dans la vallée|Honoré de Balzac
Bel-Ami|Guy de Maupassant
Une vie|Guy de Maupassant
Pierre et Jean|Guy de Maupassant
Boule de Suif|Guy de Maupassant
Le Horla|Guy de Maupassant
Contes de la bécasse|Guy de Maupassant
Voyage au centre de la Terre|Jules Verne
Vingt mille lieues sous les mers|Jules Verne
Le Tour du monde en quatre-vingts jours|Jules Verne
De la Terre à la Lune|Jules Verne
L'Île mystérieuse|Jules Verne
Michel Strogoff|Jules Verne
Les Enfants du capitaine Grant|Jules Verne
Robur-le-Conquérant|Jules Verne
Le Petit Prince|Antoine de Saint-Exupéry
Vol de nuit|Antoine de Saint-Exupéry
Terre des hommes|Antoine de Saint-Exupéry
L'Étranger|Albert Camus
La Peste|Albert Camus
La Chute|Albert Camus
Le Mythe de Sisyphe|Albert Camus
La Nausée|Jean-Paul Sartre
Huis clos|Jean-Paul Sartre
Les Mains sales|Jean-Paul Sartre
L'Amant|Marguerite Duras
Un barrage contre le Pacifique|Marguerite Duras
Moderato cantabile|Marguerite Duras
L'Écume des jours|Boris Vian
J'irai cracher sur vos tombes|Boris Vian
Zazie dans le métro|Raymond Queneau
Les Fleurs du mal|Charles Baudelaire
Une saison en enfer|Arthur Rimbaud
Alcools|Guillaume Apollinaire
Le Blé en herbe|Colette
Sido|Colette
La Gloire de mon père|Marcel Pagnol
Le Château de ma mère|Marcel Pagnol
Jean de Florette|Marcel Pagnol
Manon des sources|Marcel Pagnol
L'Enfant|Jules Vallès
Le Grand Meaulnes|Alain-Fournier
Sans famille|Hector Malot
Le Livre de la jungle|Rudyard Kipling
Le Petit Nicolas|René Goscinny
La Vie devant soi|Romain Gary
Les Racines du ciel|Romain Gary
Bonjour tristesse|Françoise Sagan
Un certain sourire|Françoise Sagan
L'Œuvre au noir|Marguerite Yourcenar
Mémoires d'Hadrien|Marguerite Yourcenar
La Promesse de l'aube|Romain Gary
La Place|Annie Ernaux
Les Années|Annie Ernaux
L'Événement|Annie Ernaux
En finir avec Eddy Bellegueule|Édouard Louis
La Vérité sur l'affaire Harry Quebert|Joël Dicker
Le Dernier des nôtres|Adélaïde de Clermont-Tonnerre
L'Élégance du hérisson|Muriel Barbery
Chanson douce|Leïla Slimani
Dans le jardin de l'ogre|Leïla Slimani
Le Pays des autres|Leïla Slimani
DATA
            ],
            [EditionFormat::BOOK, 'Un récit de littérature maghrébine francophone, avec une voix et un lieu singuliers.', <<<'DATA'
L'Enfant de sable|Tahar Ben Jelloun
La Nuit sacrée|Tahar Ben Jelloun
Cette aveuglante absence de lumière|Tahar Ben Jelloun
Partir|Tahar Ben Jelloun
Le Racisme expliqué à ma fille|Tahar Ben Jelloun
La Civilisation, ma Mère !...|Driss Chraïbi
Le Passé simple|Driss Chraïbi
Les Boucs|Driss Chraïbi
La Foule|Driss Chraïbi
Une enquête au pays|Driss Chraïbi
Le Foulard rouge|Fouad Laroui
Une année chez les Français|Fouad Laroui
De quel amour blessé|Fouad Laroui
La Vieille Dame du riad|Fouad Laroui
Le Sommeil du juste|Mahi Binebine
Les Étoiles de Sidi Moumen|Mahi Binebine
Le Griot de Marrakech|Mahi Binebine
Le Seigneur vous le rendra|Mahi Binebine
Le Fou du roi|Mahi Binebine
Rêves de femmes|Fatima Mernissi
Le Harem politique|Fatima Mernissi
Les Aït-Débrouille|Ahmed Sefrioui
La Boîte à merveilles|Ahmed Sefrioui
Le Pain nu|Mohamed Choukri
Le Temps des erreurs|Mohamed Choukri
La Répudiation|Rachid Boudjedra
Le Chapelet d'ambre|Ahmed Sefrioui
Le Jardin des sortilèges|Ahmed Sefrioui
La Grande Maison|Mohammed Dib
Nedjma|Kateb Yacine
DATA
            ],
            [EditionFormat::COMIC, 'Un album de bande dessinée francophone, à lire et à partager.', <<<'DATA'
Astérix le Gaulois|René Goscinny et Albert Uderzo
La Serpe d'or|René Goscinny et Albert Uderzo
Astérix et les Goths|René Goscinny et Albert Uderzo
Astérix gladiateur|René Goscinny et Albert Uderzo
Le Tour de Gaule d'Astérix|René Goscinny et Albert Uderzo
Astérix et Cléopâtre|René Goscinny et Albert Uderzo
Le Combat des chefs|René Goscinny et Albert Uderzo
Astérix chez les Bretons|René Goscinny et Albert Uderzo
Astérix et les Normands|René Goscinny et Albert Uderzo
Astérix légionnaire|René Goscinny et Albert Uderzo
Le Bouclier arverne|René Goscinny et Albert Uderzo
Astérix aux Jeux olympiques|René Goscinny et Albert Uderzo
Astérix en Hispanie|René Goscinny et Albert Uderzo
La Zizanie|René Goscinny et Albert Uderzo
Astérix chez les Helvètes|René Goscinny et Albert Uderzo
Le Domaine des dieux|René Goscinny et Albert Uderzo
Les Lauriers de César|René Goscinny et Albert Uderzo
Le Devin|René Goscinny et Albert Uderzo
Astérix en Corse|René Goscinny et Albert Uderzo
Le Cadeau de César|René Goscinny et Albert Uderzo
La Grande Traversée|René Goscinny et Albert Uderzo
Obélix et Compagnie|René Goscinny et Albert Uderzo
Astérix chez les Belges|René Goscinny et Albert Uderzo
Le Grand Fossé|Albert Uderzo
L'Odyssée d'Astérix|Albert Uderzo
Tintin au pays des Soviets|Hergé
Tintin au Congo|Hergé
Tintin en Amérique|Hergé
Les Cigares du pharaon|Hergé
Le Lotus bleu|Hergé
L'Oreille cassée|Hergé
L'Île noire|Hergé
Le Sceptre d'Ottokar|Hergé
Le Crabe aux pinces d'or|Hergé
L'Étoile mystérieuse|Hergé
Le Secret de la Licorne|Hergé
Le Trésor de Rackham le Rouge|Hergé
Les Sept Boules de cristal|Hergé
Le Temple du Soleil|Hergé
Tintin au Tibet|Hergé
Les Bijoux de la Castafiore|Hergé
Vol 714 pour Sydney|Hergé
Tintin et les Picaros|Hergé
Le Rayon U|Edgar P. Jacobs
La Marque jaune|Edgar P. Jacobs
Le Secret de l'Espadon|Edgar P. Jacobs
Le Mystère de la Grande Pyramide|Edgar P. Jacobs
Le Piège diabolique|Edgar P. Jacobs
S.O.S. Météores|Edgar P. Jacobs
L'Affaire du collier|Edgar P. Jacobs
Gaston Lagaffe|André Franquin
Gala de gaffes à gogo|André Franquin
Le Bureau des gaffes en gros|André Franquin
Gaffes et gadgets|André Franquin
Le Gang des gaffeurs|André Franquin
Lagaffe nous gâte|André Franquin
La Saga des gaffes|André Franquin
Le Géant de la gaffe|André Franquin
Le Nid des Marsupilamis|André Franquin
Le Dictateur et le Champignon|André Franquin
Spirou et les Héritiers|André Franquin
Le Prisonnier du Bouddha|André Franquin
QRN sur Bretzelburg|André Franquin
Le Schtroumpfissime|Peyo
La Schtroumpfette|Peyo
Les Schtroumpfs et le Cracoucass|Peyo
Le Cosmoschtroumpf|Peyo
Le Schtroumpfeur de bijoux|Peyo
Le Schtroumpf sauvage|Peyo
Le Schtroumpf financier|Peyo
Le Schtroumpf reporter|Peyo
La Flûte à six schtroumpfs|Peyo
Le Serment des Vikings|Peyo
Le Sortilège de Maltrochu|Peyo
Lucky Luke contre Pat Poker|Morris
L'Élixir du docteur Doxey|Morris
La Diligence|Morris
Le Pied-tendre|Morris
Dalton City|Morris
Le Grand Duc|Morris
La Guérison des Dalton|Morris
Le Bandit manchot|Morris
Le Cavalier blanc|Morris
Le Daily Star|Morris
Le Magot des Dalton|Morris
L'Héritage de Rantanplan|Morris
Le Chat du rabbin|Joann Sfar
La Bar-Mitsva|Joann Sfar
Le Paradis terrestre|Joann Sfar
Aya de Yopougon|Marguerite Abouet et Clément Oubrerie
Persepolis|Marjane Satrapi
Le sommet des dieux|Jirō Taniguchi
L'Arabe du futur|Riad Sattouf
Les Cahiers d'Esther|Riad Sattouf
DATA
            ],
            [EditionFormat::DVD, 'Un film de langue française, choisi pour faire découvrir le cinéma francophone.', <<<'DATA'
Le Grand Chemin|Jean-Loup Hubert
La Grande Illusion|Jean Renoir
La Règle du jeu|Jean Renoir
Les Enfants du paradis|Marcel Carné
Le Quai des brumes|Marcel Carné
Les Visiteurs du soir|Marcel Carné
Les 400 Coups|François Truffaut
Jules et Jim|François Truffaut
La Nuit américaine|François Truffaut
Le Dernier Métro|François Truffaut
À bout de souffle|Jean-Luc Godard
Le Mépris|Jean-Luc Godard
Pierrot le Fou|Jean-Luc Godard
Hiroshima mon amour|Alain Resnais
L'Année dernière à Marienbad|Alain Resnais
Le Samouraï|Jean-Pierre Melville
L'Armée des ombres|Jean-Pierre Melville
Le Cercle rouge|Jean-Pierre Melville
Les Parapluies de Cherbourg|Jacques Demy
Les Demoiselles de Rochefort|Jacques Demy
Peau d'âne|Jacques Demy
Le Salaire de la peur|Henri-Georges Clouzot
Les Diaboliques|Henri-Georges Clouzot
La Piscine|Jacques Deray
Le Grand Bleu|Luc Besson
Léon|Luc Besson
Le Cinquième Élément|Luc Besson
Le Fabuleux Destin d'Amélie Poulain|Jean-Pierre Jeunet
Un long dimanche de fiançailles|Jean-Pierre Jeunet
Delicatessen|Jean-Pierre Jeunet
La Haine|Mathieu Kassovitz
Le Dîner de cons|Francis Veber
Les Visiteurs|Jean-Marie Poiré
Le Père Noël est une ordure|Jean-Marie Poiré
Le Grand Blond avec une chaussure noire|Yves Robert
La Guerre des boutons|Yves Robert
La Traversée de Paris|Claude Autant-Lara
La Grande Vadrouille|Gérard Oury
Le Corniaud|Gérard Oury
Les Aventures de Rabbi Jacob|Gérard Oury
Intouchables|Olivier Nakache et Éric Toledano
Le Sens de la fête|Olivier Nakache et Éric Toledano
La Famille Bélier|Éric Lartigau
Les Choristes|Christophe Barratier
Bienvenue chez les Ch'tis|Dany Boon
Le Prénom|Alexandre de La Patellière et Matthieu Delaporte
La Môme|Olivier Dahan
Un prophète|Jacques Audiard
De rouille et d'os|Jacques Audiard
Le Goût des autres|Agnès Jaoui
La Cité de la peur|Alain Berbérian
La Chèvre|Francis Veber
Les Tontons flingueurs|Georges Lautner
La Folie des grandeurs|Gérard Oury
Le Roi et l'Oiseau|Paul Grimault
Les Triplettes de Belleville|Sylvain Chomet
Kirikou et la Sorcière|Michel Ocelot
Azur et Asmar|Michel Ocelot
Soleil Ô|Med Hondo
La Bataille d'Alger|Gillo Pontecorvo
La Noire de...|Ousmane Sembène
Le Thé au harem d'Archimède|Mehdi Charef
Ali Zaoua, prince de la rue|Nabil Ayouch
Les Chevaux de Dieu|Nabil Ayouch
Much Loved|Nabil Ayouch
Mille mois|Faouzi Bensaïdi
Mort à vendre|Faouzi Bensaïdi
Le Bleu du caftan|Maryam Touzani
Adam|Maryam Touzani
Marock|Laïla Marrakchi
Le Grand Voyage|Ismaël Ferroukhi
Hors-la-loi|Rachid Bouchareb
Indigènes|Rachid Bouchareb
La Source des femmes|Radu Mihaileanu
Va, vis et deviens|Radu Mihaileanu
La Graine et le Mulet|Abdellatif Kechiche
La Vie d'Adèle|Abdellatif Kechiche
Les Roseaux sauvages|André Téchiné
La Belle et la Bête|Jean Cocteau
Les Yeux sans visage|Georges Franju
Le Trou|Jacques Becker
Ascenseur pour l'échafaud|Louis Malle
Au revoir les enfants|Louis Malle
La Nuit du 12|Dominik Moll
Anatomie d'une chute|Justine Triet
Portrait de la jeune fille en feu|Céline Sciamma
Tomboy|Céline Sciamma
La Famille Wolberg|Axelle Ropert
La Promesse|Jean-Pierre et Luc Dardenne
Rosetta|Jean-Pierre et Luc Dardenne
Le Huitième Jour|Jaco Van Dormael
La Vie est un long fleuve tranquille|Étienne Chatiliez
Le Bonheur est dans le pré|Étienne Chatiliez
Les Bronzés|Patrice Leconte
Les Bronzés font du ski|Patrice Leconte
Ridicule|Patrice Leconte
La Belle Verte|Coline Serreau
Trois Hommes et un couffin|Coline Serreau
DATA
            ],
        ];

        $records = [];
        foreach ($groups as [$format, $description, $data]) {
            foreach (explode("\n", trim($data)) as $row) {
                [$title, $author] = explode('|', $row, 2);
                $records[] = [
                    'title' => $title,
                    'author' => $author,
                    'format' => $format,
                    'description' => match ($format) {
                        EditionFormat::BOOK => sprintf(
                            str_contains($description, 'maghrébine')
                                ? 'Une œuvre de littérature marocaine francophone de %s.'
                                : 'Un texte du patrimoine littéraire français de %s.',
                            $author,
                        ),
                        EditionFormat::COMIC => sprintf('Un album de bande dessinée francophone de %s.', $author),
                        EditionFormat::DVD => sprintf('Un film francophone réalisé par %s.', $author),
                    },
                ];
            }
        }

        if (count($records) !== 320) {
            throw new \LogicException(sprintf('The curated demo catalogue must contain 320 works; found %d.', count($records)));
        }

        return $records;
    }
}
