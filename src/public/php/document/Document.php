<?php
/**
 * Classe Document (Django Style)
 * Gère les fichiers attachés aux chansons, songbooks, etc.
 */

if (!defined("BR_REQUETE")) {
    define("BR_REQUETE", "<br>Requete : ");
}
if (!defined("DOSSIER_DATA")) {
    define("DOSSIER_DATA" , defined('PUBLIC_DATA_DIR') ? PUBLIC_DATA_DIR . '/' : __DIR__ . "/../../data/");
}

require_once dirname(__DIR__) . "/lib/utilssi.php";
require_once dirname(__DIR__) . "/lib/configMysql.php";
// require_once dirname(__DIR__) . "/liens/lienDocSongbook.php"; // Sera chargé par l'autoloader si besoin

class Document
{
    /**
     * Cherche les documents correspondant à un critère
     */
    public static function chercheDocuments($critere, $valeur, $critereTri = 'nom', $bTriAscendant = true)
    {
        $maRequete = "SELECT id, nom, tailleKo, date, version, nomTable, idTable, idUser, hits FROM document WHERE $critere LIKE '$valeur' ORDER BY $critereTri";
        $maRequete = !$bTriAscendant ? $maRequete . " DESC" : $maRequete . " ASC";
        $result = $_SESSION ['mysql']->query($maRequete) or die ("Problème cherchedocument #1 : " . $_SESSION ['mysql']->error);
        return $result;
    }

    /**
     * Cherche un document et le renvoie s'il existe (tableau associatif)
     */
    public static function chercheDocument($id)
    {
        $maRequete = "SELECT id, nom, tailleKo, date, version, nomTable, idTable, idUser, hits FROM document WHERE document.id = '$id'";
        $result = $_SESSION ['mysql']->query($maRequete) or die ("Problème cherchedocument #2 : " . $_SESSION ['mysql']->error);
        if (is_object($result) && method_exists($result, 'fetch_assoc')) {
            $ligne = $result->fetch_assoc();
            return $ligne ?: 0;
        }
        return 0;
    }

    /**
     * Cherche un document par nom, table et id (tableau associatif)
     */
    public static function chercheDocumentNomTableId($nom, $table, $id)
    {
        $maRequete = "SELECT id, nom, tailleKo, date, version, nomTable, idTable, idUser, hits FROM document WHERE document.nom = '$nom' AND document.idTable = '$id' AND document.nomTable = '$table'";
        $result = $_SESSION ['mysql']->query($maRequete) or die ("Problème cherchedocument #3 : " . $_SESSION ['mysql']->error);
        if (is_object($result) && method_exists($result, 'fetch_assoc')) {
            $ligne = $result->fetch_assoc();
            return $ligne ?: 0;
        }
        return 0;
    }

    /**
     * Cherche les documents d'une entree d'une table et les renvoie s'ils existent
     */
    public static function chercheDocumentsTableId($table, $id)
    {
        $maRequete = "SELECT id, nom, tailleKo, date, version, nomTable, idTable, idUser, hits FROM document WHERE document.idTable = '$id' AND document.nomTable = '$table' ORDER BY document.id ASC";
        $result = $_SESSION ['mysql']->query($maRequete) or die ("Problème chercheDocumentsTableId #3 : " . $_SESSION ['mysql']->error);
        return ($result);
    }

    /**
     * Compose le nom du fichier avec sa version
     */
    /**
     * Compose le nom du fichier avec sa version
     * Format : nom_fichier-v{version}.ext
     * Si la version est absente ou vide, repli strict sur 1 pour éviter "-v.ext"
     */
    public static function composeNomVersion($nom, $version = 1)
    {
        $ext = strrchr($nom, ".");
        $nomSec = str_replace($ext, "", $nom);
        $v = (!empty($version) || $version === 0 || $version === '0') ? $version : 1;
        return $nomSec . "-v$v" . $ext;
    }

    /**
     * Crée un document en base de données
     */
    public static function creeDocument($nom, $tailleKo, $nomTable, $idTable)
    {
        $date = date("d/m/y");
        $date = convertitDateJJMMAAAAversMySql($date);
        $version = 1;

        $resultat = self::chercheDocumentNomTableId($nom, $nomTable, $idTable);
        if ($resultat != NULL) {
            return false;
        }
        $idUser = $_SESSION ['id'] ?? 1;
        $maRequete = "INSERT INTO document VALUES (NULL, '$nom', '$tailleKo', '$date', '$version', '$nomTable', '$idTable', '$idUser', '0')";
        $result = $_SESSION ['mysql']->query($maRequete) or die ("Problème creedocument#1 : " . $_SESSION ['mysql']->error);
        return $result;
    }

    /**
     * Modifie un document par son ID (incrémente la version)
     * Permet aussi de changer le nom (ex: changement d'extension ou conversion webp)
     */
    public static function modifieDocumentParId($id, $nom, $tailleKo)
    {
        $date = date("d/m/y");
        $date = convertitDateJJMMAAAAversMySql($date);
        $idUser = $_SESSION ['id'] ?? 1;

        $resultat = self::chercheDocument($id);
        if ($resultat == NULL) {
            return false;
        }
        $versionActuelle = isset($resultat['version']) ? (int)$resultat['version'] : 1;
        $version = $versionActuelle + 1;

        $maRequete = "UPDATE document SET nom = '$nom', tailleKo = '$tailleKo', date = '$date', version = '$version', idUser = '$idUser'
	        WHERE id = '$id'";
        $_SESSION ['mysql']->query($maRequete) or die ("Problème modifiedocumentParId #1 : " . $_SESSION ['mysql']->error . BR_REQUETE . $maRequete);

        return $version;
    }

    /**
     * Modifie un document (incrémente la version)
     */
    public static function modifieDocument($nom, $tailleKo, $nomTable, $idTable)
    {
        $date = date("d/m/y");
        $date = convertitDateJJMMAAAAversMySql($date);
        $idUser = $_SESSION ['id'] ?? 1;

        $resultat = self::chercheDocumentNomTableId($nom, $nomTable, $idTable);
        if ($resultat == NULL) {
            return false;
        }
        $versionActuelle = isset($resultat['version']) ? (int)$resultat['version'] : 1;
        $version = $versionActuelle + 1;

        $maRequete = "UPDATE  document SET tailleKo = '$tailleKo', date = '$date', version = '$version', idUser = '$idUser'
	        WHERE nom = '$nom' AND nomTable = '$nomTable' and idTable = '$idTable'";
        $_SESSION ['mysql']->query($maRequete) or die ("Problème modifiedocument #1 : " . $_SESSION ['mysql']->error . BR_REQUETE . $maRequete);

        return $version;
    }

    /**
     * Renomme un document
     */
    public static function renommeDocument($id, $nouveauNom)
    {
        $document = self::chercheDocument($id);
        if (!$document) return -1;

        $nomTable = $document['nomTable'] ?? '';
        $idTable = (int)($document['idTable'] ?? 0);
        $idUser = $_SESSION['id'] ?? 1;
        $numVersion = $document['version'] ?? 1;
        $ancienNomBase = $document['nom'] ?? '';

        $nouveauNom = basename($nouveauNom);
        $pathInfo = pathinfo($nouveauNom);
        $extension = isset($pathInfo['extension']) ? "." . $pathInfo['extension'] : "";
        $nomSansExt = $pathInfo['filename'];
        $nomSansExt = preg_replace('/-v[0-9]+$/', '', $nomSansExt);
        $nouveauNomFinal = $nomSansExt . $extension;

        $repertoire = DOSSIER_DATA . $nomTable . "s/" . $idTable . "/";
        $nouveauNomFic = $repertoire . self::composeNomVersion($nouveauNomFinal, $numVersion);

        if (file_exists($nouveauNomFic)) {
            return -2;
        }

        $ancienNomFic = $repertoire . self::composeNomVersion($ancienNomBase, $numVersion);
        if (file_exists($ancienNomFic)) {
            if (!rename($ancienNomFic, $nouveauNomFic)) {
                return -3;
            }
        }

        $maRequete = "UPDATE document SET nom = ?, idUser = ? WHERE id = ?";
        $stmt = $_SESSION['mysql']->prepare($maRequete);
        $stmt->bind_param("sii", $nouveauNomFinal, $idUser, $id);
        
        if ($stmt->execute()) {
            return 1;
        }
        return -4;
    }

    /**
     * Supprime un document
     */
    public static function supprimeDocument($id)
    {
        $maRequete = "DELETE FROM document WHERE id='$id'";
        $_SESSION ['mysql']->query($maRequete) or die ("Problème #1 dans supprimedocument : " . $_SESSION ['mysql']->error);
        // Les liens songbooks sont gérés via lienDocSongbook::supprimeliensDocSongbookDuDocument
        if (function_exists('supprimeliensDocSongbookDuDocument')) {
            supprimeliensDocSongbookDuDocument($id);
        }
    }

    public static function creeModifieDocument($nom, $tailleKo, $nomTable, $idTable)
    {
        $resultat = self::chercheDocumentNomTableId($nom, $nomTable, $idTable);
        if ($resultat == NULL) {
            return self::creeDocument($nom, $tailleKo, $nomTable, $idTable);
        }
        return self::modifieDocument($nom, $tailleKo, $nomTable, $idTable);
    }

    public static function lienUrlAffichageDocument($idDoc)
    {
        $ligne = self::chercheDocument($idDoc);
        if ($ligne && is_array($ligne)) {
            $nomTable = $ligne['nomTable'] ?? '';
            $idTable = (int)($ligne['idTable'] ?? 0);
            $nom = $ligne['nom'] ?? '';
            $version = $ligne['version'] ?? 1;
            $nomVersionne = self::composeNomVersion($nom, $version);

            // On utilise un chemin relatif web plutôt que DOSSIER_DATA (qui est physique)
            return "../../data/" . $nomTable . "s/" . $idTable . "/" . $nomVersionne;
        }
        return "";
    }

    public static function lienUrlTelechargeDocument($idDoc)
    {
        $ligne = self::chercheDocument($idDoc);
        if ($ligne && is_array($ligne)) {
            $id = (int)($ligne['id'] ?? 0);
            return "getdoc.php?doc=" . $id;
        }
        return "";
    }

    public static function imageTableId($table, $id)
    {
        $maRequete = "SELECT id, nom, tailleKo, date, version, nomTable, idTable, idUser, hits FROM document WHERE document.idTable = '$id' AND document.nomTable='$table' ";
        $maRequete .= " AND ( document.nom LIKE '%.png' OR document.nom LIKE '%.jpg' OR document.nom LIKE '%.webp')";
        $result = $_SESSION ['mysql']->query($maRequete) or die ("Problème imageSongbook #1 : " . $_SESSION ['mysql']->error);
        
        $tableImages = array();
        while ($ligne = $result->fetch_assoc()) {
            array_push($tableImages, $ligne);
        }
        if (empty($tableImages)) {
            return ("");
        }
        $imageChoisie = rand(0, count($tableImages) - 1);
        $ligne = $tableImages [$imageChoisie];
        $nom = $ligne['nom'] ?? '';
        $version = $ligne['version'] ?? 1;
        return (self::composeNomVersion($nom, $version));
    }
}

// --- FONCTIONS WRAPPERS (POUR COMPATIBILITÉ) ---

function chercheDocuments($critere, $valeur, $critereTri = 'nom', $bTriAscendant = true) {
    return Document::chercheDocuments($critere, $valeur, $critereTri, $bTriAscendant);
}
function chercheDocument($id) {
    return Document::chercheDocument($id);
}
function chercheDocumentNomTableId($nom, $table, $id) {
    return Document::chercheDocumentNomTableId($nom, $table, $id);
}
function chercheDocumentsTableId($table, $id) {
    return Document::chercheDocumentsTableId($table, $id);
}
function composeNomVersion($nom, $version) {
    return Document::composeNomVersion($nom, $version);
}
function creeDocument($nom, $tailleKo, $nomTable, $idTable) {
    return Document::creeDocument($nom, $tailleKo, $nomTable, $idTable);
}
function modifieDocument($nom, $tailleKo, $nomTable, $idTable) {
    return Document::modifieDocument($nom, $tailleKo, $nomTable, $idTable);
}
function renommeDocument($id, $nouveauNom) {
    return Document::renommeDocument($id, $nouveauNom);
}
function supprimeDocument($id) {
    Document::supprimeDocument($id);
}
function creeModifieDocument($nom, $tailleKo, $nomTable, $idTable) {
    return Document::creeModifieDocument($nom, $tailleKo, $nomTable, $idTable);
}
function imageTableId($table, $id) {
    return Document::imageTableId($table, $id);
}
function lienUrlAffichageDocument($idDoc) {
    return Document::lienUrlAffichageDocument($idDoc);
}
function lienUrlTelechargeDocument($idDoc) {
    return Document::lienUrlTelechargeDocument($idDoc);
}
