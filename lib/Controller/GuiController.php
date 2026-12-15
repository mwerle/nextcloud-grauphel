<?php
/**
 * Part of grauphel
 *
 * PHP version 5
 *
 * @category  Tools
 * @package   Grauphel
 * @author    Christian Weiske <cweiske@cweiske.de>
 * @copyright 2014 Christian Weiske
 * @license   http://www.gnu.org/licenses/agpl.html GNU AGPL v3
 * @link      http://cweiske.de/grauphel.htm
 */
namespace OCA\Grauphel\Controller;

use \OCP\AppFramework\Controller;
use \OCP\AppFramework\Http\TemplateResponse;

/**
 * Owncloud frontend
 *
 * @category  Tools
 * @package   Grauphel
 * @author    Christian Weiske <cweiske@cweiske.de>
 * @copyright 2014 Christian Weiske
 * @license   http://www.gnu.org/licenses/agpl.html GNU AGPL v3
 * @version   Release: @package_version@
 * @link      http://cweiske.de/grauphel.htm
 */
class GuiController extends Controller
{
    /**
     * @var \OCP\IDateTimeFormatter
     */
    protected $dateFormatter;

    /**
     * @var \OCP\IDBConnection
     */
    protected $db;

    /**
     * @var \OCP\IUser|null
     */
    protected $user;

    /**
     * @var \OCP\IURLGenerator
     */
    protected $urlGen;

    /**
     * constructor of the controller
     *
     * @param string   $appName Name of the app
     * @param IRequest $request Instance of the request
     */
    public function __construct($appName, \OCP\IRequest $request, $user, $urlGen, \OCP\IDateTimeFormatter $dateFormatter, \OCP\IDBConnection $db)
    {
        parent::__construct($appName, $request);
        $this->user   = $user;
        $this->urlGen = $urlGen;
        $this->dateFormatter = $dateFormatter;
        $this->db = $db;
    }

    /**
     * Main page /
     *
     * Tomdroid wants this to be a public page. Sync fails otherwise.
     *
     * @NoAdminRequired
     * @NoCSRFRequired
     * @PublicPage
     */
    public function index()
    {
        try {
            $this->checkDeps();
        } catch (\Exception $e) {
            $res = new TemplateResponse('grauphel', 'error');
            $res->setParams(
                array(
                    'message' => $e->getMessage(),
                    'code' => $e->getCode(),
                )
            );
            return $res;
        }

        $res = new TemplateResponse('grauphel', 'index');
        $res->setParams(
            array(
                'apiroot' => $this->getApiRootUrl(),
                'apiurl'  => $this->urlGen->linkToRoute('grauphel.api.index')
            )
        );
        $this->addNavigation($res);
        $this->addStats($res);
        return $res;
    }

    /**
     * Show contents of a note
     *
     * @NoAdminRequired
     * @NoCSRFRequired
     */
    public function note($guid)
    {
        $res = new TemplateResponse('grauphel', 'gui-note');

        $note = $this->getNotes()->load($guid, false);
        if ($note === null) {
            $res = new \OCA\Grauphel\Response\ErrorResponse('Note does not exist');
            $res->setStatus(\OCP\AppFramework\Http::STATUS_NOT_FOUND);
            return $res;
        }

        $converter = new \OCA\Grauphel\Converter\Html();
        $converter->internalLinkHandler = array($this, 'noteLinkHandler');

        try {
            $contentHtml = $converter->convert($note->{'note-content'});
        } catch (\OCA\Grauphel\Converter\Exception $e) {
            $contentHtml = '<div class="error">'
                . '<p>There was an error converting the note to HTML:</p>'
                . '<blockquote><tt>' . htmlspecialchars($e->getMessage()) . '</tt></blockquote>'
                . '<p>Please open a bug report at'
                . ' <a class="lined" href="http://github.com/cweiske/grauphel/issues">'
                . 'github.com/cweiske/grauphel/issues</a>'
                . ' and attach the XML version of the note.'
                . '</div>';
        }

        $mdConverter = new \OCA\Grauphel\Converter\Markdown();
        $markdown = $mdConverter->fromTomboyXml($note->{'note-content'});

        $activeNotebooks = array();
        if (isset($note->tags) && is_array($note->tags)) {
            foreach ($note->tags as $tag) {
                if (strpos($tag, 'system:notebook:') === 0) {
                    $activeNotebooks[] = substr($tag, 16);
                }
            }
        }

        $storage = $this->getNotes();
        $allNotesList = array();
        foreach ($storage->loadNotesOverview(null, 'grauphel:special:all') as $n) {
            $allNotesList[] = array(
                'guid' => $n['guid'],
                'title' => htmlspecialchars_decode($n['title'], ENT_QUOTES | ENT_HTML5),
            );
        }

        $res->setParams(
            array(
                'note' => $note,
                'note-content' => $contentHtml,
                'markdown' => $markdown,
                'noteNotebooks' => $activeNotebooks,
                'allNotebooks' => $this->getAllNotebookNames($storage),
                'allNotes' => $allNotesList,
                'links' => array(
                    'html' => $this->urlGen->linkToRoute(
                        'grauphel.notes.html', array('guid' => $guid)
                    ),
                    'json' => $this->urlGen->linkToRoute(
                        'grauphel.api.note', array(
                            'guid' => $guid, 'username' => $this->user->getUid()
                        )
                    ),
                    'text' => $this->urlGen->linkToRoute(
                        'grauphel.notes.text', array('guid' => $guid)
                    ),
                    'xml' => $this->urlGen->linkToRoute(
                        'grauphel.notes.xml', array('guid' => $guid)
                    ),
                )
            )
        );

        $selectedRawtag = 'grauphel:special:untagged';
        if (count($note->tags) > 0) {
            $selectedRawtag = $note->tags[0];
        }

        $this->addNavigation($res, $selectedRawtag);
        $this->addGlobalVars($res);

        return $res;
    }

    /**
     * Create a new note and return its URL and GUID
     *
     * @NoAdminRequired
     *
     * @return \OCP\AppFramework\Http\JSONResponse
     */
    public function noteCreate()
    {
        $storage = $this->getNotes();
        $guid = $this->generateUuidV4();
        $now = gmdate('c');

        $syncData = $storage->loadSyncData();
        $newRev = $syncData->latestSyncRevision + 1;

        $initialNotebook = trim((string) $this->request->getParam('notebook', ''));

        $tags = array();
        if ($initialNotebook !== '') {
            $tags[] = 'system:notebook:' . $initialNotebook;
        }

        $existingTitles = array();
        foreach ($storage->loadNotesOverview(null, 'grauphel:special:all') as $item) {
            $existingTitles[mb_strtolower(html_entity_decode((string) $item['title'], ENT_QUOTES | ENT_XML1, 'UTF-8'), 'UTF-8')] = true;
        }
        $defaultTitle = 'New Note';
        $counter = 2;
        while (isset($existingTitles[mb_strtolower($defaultTitle, 'UTF-8')])) {
            $defaultTitle = 'New Note ' . $counter;
            $counter++;
        }

        $note = $storage->load($guid, true);
        $note->title = $defaultTitle;
        $note->{'note-content'} = $defaultTitle . "\n\n";
        $note->{'note-content-version'} = 0.3;
        $note->{'create-date'} = $now;
        $note->{'last-change-date'} = $now;
        $note->{'last-metadata-change-date'} = $now;
        $note->{'last-sync-revision'} = $newRev;
        $note->tags = $tags;

        $storage->save($note);
        $syncData->latestSyncRevision = $newRev;
        $storage->saveSyncData($syncData);

        return new \OCP\AppFramework\Http\JSONResponse(array(
            'status' => 'ok',
            'guid'   => $guid,
            'url'    => $this->urlGen->linkToRoute('grauphel.gui.note', array('guid' => $guid)),
        ));
    }

    /**
     * Save edited Markdown content and notebook tags for a note
     *
     * @param string $guid Note identifier
     *
     * @NoAdminRequired
     *
     * @return \OCP\AppFramework\Http\JSONResponse
     */
    public function noteSave($guid)
    {
        $storage = $this->getNotes();
        $note = $storage->load($guid, false);
        if ($note === null) {
            return new \OCP\AppFramework\Http\JSONResponse(
                array('status' => 'error', 'message' => 'Note does not exist'),
                \OCP\AppFramework\Http::STATUS_NOT_FOUND
            );
        }

        $markdown = (string) $this->request->getParam('markdown', '');
        $notebooksParam = $this->request->getParam('notebooks', array());
        if (is_string($notebooksParam)) {
            $decoded = json_decode($notebooksParam, true);
            $notebooksParam = is_array($decoded) ? $decoded : array();
        }

        $overview = $storage->loadNotesOverview(null, 'grauphel:special:all');
        $allTitles = array();
        $otherTitlesLower = array();
        foreach ($overview as $item) {
            $decodedTitle = html_entity_decode((string) $item['title'], ENT_QUOTES | ENT_XML1, 'UTF-8');
            $allTitles[] = $decodedTitle;
            if ($item['guid'] !== $guid) {
                $otherTitlesLower[mb_strtolower(trim($decodedTitle), 'UTF-8')] = true;
            }
        }

        $mdConverter = new \OCA\Grauphel\Converter\Markdown();
        try {
            $converted = $mdConverter->toTomboyXml($markdown, $allTitles);
        } catch (\Exception $e) {
            return new \OCP\AppFramework\Http\JSONResponse(
                array('status' => 'error', 'message' => $e->getMessage()),
                \OCP\AppFramework\Http::STATUS_BAD_REQUEST
            );
        }

        $candidateTitle = html_entity_decode($converted['title'], ENT_QUOTES | ENT_XML1, 'UTF-8');
        if (isset($otherTitlesLower[mb_strtolower(trim($candidateTitle), 'UTF-8')])) {
            return new \OCP\AppFramework\Http\JSONResponse(
                array('status' => 'error', 'message' => 'A note with the title "' . $candidateTitle . '" already exists.'),
                \OCP\AppFramework\Http::STATUS_BAD_REQUEST
            );
        }

        $newTags = array();
        foreach ($note->tags as $existingTag) {
            if (substr($existingTag, 0, 16) !== 'system:notebook:') {
                $newTags[] = $existingTag;
            }
        }
        $cleanNotebooks = array();
        foreach ($notebooksParam as $nb) {
            $nb = trim((string) $nb);
            if ($nb !== '' && !in_array($nb, $cleanNotebooks, true)) {
                $cleanNotebooks[] = $nb;
                $newTags[] = 'system:notebook:' . $nb;
            }
        }
        sort($cleanNotebooks, SORT_FLAG_CASE | SORT_STRING);

        $now = gmdate('c');
        $syncData = $storage->loadSyncData();
        $newRev = $syncData->latestSyncRevision + 1;

        $note->title = $converted['title'];
        $note->{'note-content'} = $converted['xml'];
        if (empty($note->{'note-content-version'})) {
            $note->{'note-content-version'} = 0.3;
        }
        $note->{'last-change-date'} = $now;
        $note->{'last-metadata-change-date'} = $now;
        $note->{'last-sync-revision'} = $newRev;
        $note->tags = $newTags;

        $storage->save($note);
        $syncData->latestSyncRevision = $newRev;
        $storage->saveSyncData($syncData);

        $htmlConverter = new \OCA\Grauphel\Converter\Html();
        $htmlConverter->internalLinkHandler = array($this, 'noteLinkHandler');
        $renderedHtml = $htmlConverter->convert($note->{'note-content'});
        $normalizedMd = $mdConverter->fromTomboyXml($note->{'note-content'});

        return new \OCP\AppFramework\Http\JSONResponse(array(
            'status'       => 'ok',
            'title'        => $note->title,
            'renderedHtml' => $renderedHtml,
            'markdown'     => $normalizedMd,
            'notebooks'    => $cleanNotebooks,
            'allNotebooks' => $this->getAllNotebookNames($storage),
            'lastModified' => $this->dateFormatter->formatDate(strtotime($now)),
        ));
    }

    /**
     * Delete a note and bump the user sync revision
     *
     * @param string $guid Note identifier
     *
     * @NoAdminRequired
     *
     * @return \OCP\AppFramework\Http\JSONResponse
     */
    public function noteDelete($guid)
    {
        $storage = $this->getNotes();
        $note = $storage->load($guid, false);
        if ($note === null) {
            return new \OCP\AppFramework\Http\JSONResponse(
                array('status' => 'error', 'message' => 'Note does not exist'),
                \OCP\AppFramework\Http::STATUS_NOT_FOUND
            );
        }

        $storage->delete($guid);
        $syncData = $storage->loadSyncData();
        $syncData->latestSyncRevision = $syncData->latestSyncRevision + 1;
        $storage->saveSyncData($syncData);

        return new \OCP\AppFramework\Http\JSONResponse(array(
            'status' => 'ok',
            'url'    => $this->urlGen->linkToRoute('grauphel.gui.tag', array('rawtag' => 'grauphel:special:all')),
        ));
    }

    /**
     * Collect sorted unique notebook names across all notes of the current user
     *
     * @param \OCA\Grauphel\Storage\NoteStorage $storage Note storage instance
     *
     * @return array Sorted list of notebook names
     */
    protected function getAllNotebookNames($storage)
    {
        $names = array();
        foreach ($storage->getTags() as $rawtag) {
            if (substr($rawtag, 0, 16) === 'system:notebook:') {
                $names[] = substr($rawtag, 16);
            }
        }
        $names = array_values(array_unique($names));
        sort($names, SORT_FLAG_CASE | SORT_STRING);
        return $names;
    }

    /**
     * Generate a random RFC 4122 version 4 UUID
     *
     * @return string UUIDv4 string
     */
    protected function generateUuidV4()
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public function noteLinkHandler($noteTitle)
    {
        $guid = $this->getNotes()->loadGuidByTitle($noteTitle);
        if ($guid === null) {
            return '#';
        }
        return $this->urlGen->linkToRoute(
            'grauphel.gui.note', array('guid' => $guid)
        );
    }

    /**
     * Show all notes of a tag
     *
     * @NoAdminRequired
     * @NoCSRFRequired
     */
    public function tag($rawtag)
    {
        $rawtag = $this->unescapeTagFromUrl($rawtag);
        $notes = $this->getNotes()->loadNotesOverview(null, $rawtag, true);

        $sortby = $this->request->getParam('sortby');
        if ($sortby === null || $sortby === '') {
            $sortby = 'title';
        }

        switch ($sortby) {
        case 'title':
            usort(
                $notes,
                function($noteA, $noteB) {
                    return strcasecmp($noteA['title'], $noteB['title']);
                }
            );
            break;
        case 'date':
            usort(
                $notes,
                function($noteA, $noteB) {
                    return strcmp($noteB['last-change-date'], $noteA['last-change-date']);
                }
            );
            break;
        }

        foreach ($notes as &$note) {
            $diffInDays = intval(
                (time() - strtotime($note['last-change-date'])) / 86400
            );
            $value = 0 + $diffInDays;
            if ($value > 160) {
                $value = 160;
            }
            $note['dateColor'] = '#' . str_repeat(sprintf('%02X', $value), 3);
        }

        $res = new TemplateResponse('grauphel', 'tag');
        $res->setParams(
            array(
                'tag'    => $this->getPrettyTagName($rawtag),
                'rawtag' => $rawtag,
                'notes'  => $notes,
                'tagUrl' => $this->urlGen->linkToRoute(
                    'grauphel.gui.tag',
                    array('rawtag' => $this->escapeTagForUrl($rawtag))
                ),
            )
        );
        $this->addGlobalVars($res);
        $this->addNavigation($res, $rawtag);

        return $res;
    }

    /**
     * Show access tokens
     *
     * @NoAdminRequired
     * @NoCSRFRequired
     */
    public function tokens()
    {
        $tokens = new \OCA\Grauphel\Storage\TokenStorage($this->db);
        $res = new TemplateResponse('grauphel', 'tokens');
        $res->setParams(
            array(
                'tokens' => $tokens->loadForUser(
                    $this->user->getUid(), 'access'
                ),
                'client' => new \OCA\Grauphel\Auth\Client(),
                'username' => $this->user->getUid(),
            )
        );
        $this->addGlobalVars($res);
        $this->addNavigation($res, null);

        return $res;
    }

    /**
     * Allow the user to clear his database
     *
     * @NoAdminRequired
     * @NoCSRFRequired
     */
    public function database($reset = null)
    {
        $res = new TemplateResponse('grauphel', 'gui-database');
        $res->setParams(
            array(
                'reset' => $reset,
                'requesttoken' => '',
            )
        );
        $this->addGlobalVars($res);
        $this->addNavigation($res, null);
        $this->addStats($res);

        return $res;
    }

    /**
     * Resets the database by deleting all notes and deleting the user's
     * sync data.
     *
     * @NoAdminRequired
     */
    public function databaseReset()
    {
        $reset = false;
        $username = $this->request->getParam('username');
        if (is_string($username) && $username !== '' && $username === $this->user->getUid()) {
            $notes = $this->getNotes();
            $notes->deleteAll();
            $notes->deleteSyncData();
            $reset = true;
        }

        return $this->database($reset);
    }

    /**
     * Register some variables that templates will probably need.
     *
     * @return void
     */
    protected function addGlobalVars(TemplateResponse $res)
    {
        $params = $res->getParams();
        $params['date']   = $this->dateFormatter;
        $params['urlGen'] = $this->urlGen;
        $res->setParams($params);
    }

    protected function addNavigation(TemplateResponse $res, $selectedRawtag = null)
    {
        $nav = new \OCP\Template('grauphel', 'appnavigation', '');
        $nav->assign('apiroot', $this->getApiRootUrl());
        $nav->assign('tags', array());
        $nav->assign('tags_count', 0);
        $nav->assign('notes_count', 0);
        $nav->assign('urlGen', $this->urlGen);
        $nav->assign('isLoggedIn', $this->user !== null);

        if ($this->user === null) {
            return;
        }

        $rawtags = $this->getNotes()->getTags();
        sort($rawtags);
        array_unshift(
            $rawtags,
            'grauphel:special:all', 'grauphel:special:untagged'
        );

        $tags = array();
        foreach ($rawtags as $rawtag) {
            $name = $this->getPrettyTagName($rawtag);
            if ($name !== false) {
                $tags[] = array(
                    'name' => $name,
                    'id'   => $rawtag,
                    'href' => $this->urlGen->linkToRoute(
                        'grauphel.gui.tag',
                        array('rawtag' => $this->escapeTagForUrl($rawtag))
                    ),
                    'selected' => $rawtag == $selectedRawtag,
                );
            }
        }
        $nav->assign('tags', $tags);
        $nav->assign('notes_count', count($this->getNotes()->loadNotesOverview()));
        $nav->assign('tags_count', count($tags));

        $params = $res->getParams();
        $params['appNavigation'] = $nav->fetchPage();
        $res->setParams($params);

    }

    protected function addStats(TemplateResponse $res)
    {
        if ($this->user === null) {
            return;
        }

        $username = $this->user->getUid();
        $notes  = $this->getNotes();
        $tokens = new \OCA\Grauphel\Storage\TokenStorage($this->db);

        $nav = new \OCP\Template('grauphel', 'indexStats', '');
        $nav->assign('notes', count($notes->loadNotesOverview()));
        $nav->assign('syncrev', $notes->loadSyncData()->latestSyncRevision);
        $nav->assign('tokens', count($tokens->loadForUser($username, 'access')));
        $nav->assign('urlGen', $this->urlGen);

        $params = $res->getParams();
        $params['stats'] = $nav->fetchPage();
        $res->setParams($params);
    }

    protected function checkDeps()
    {
        if (!class_exists('OAuthProvider')) {
            throw new \Exception('PHP extension "oauth" is required', 1001);
        }
    }

    protected function getApiRootUrl()
    {
        //we need to remove the trailing / for tomdroid and conboy
        return rtrim(
            $this->urlGen->getAbsoluteURL(
                $this->urlGen->linkToRoute('grauphel.gui.index')
            ),
            '/'
        );
    }

    protected function getNotes()
    {
        $username = $this->user->getUid();
        $notes  = new \OCA\Grauphel\Storage\NoteStorage($this->urlGen, $this->db);
        $notes->setUsername($username);
        return $notes;
    }

    protected function getPrettyTagName($rawtag)
    {
        if (substr($rawtag, 0, 16) == 'system:notebook:') {
            return substr($rawtag, 16);
        } else if (substr($rawtag, 0, 17) == 'grauphel:special:') {
            return '*' . substr($rawtag, 17) . '*';
        }
        return false;
    }

    protected function escapeTagForUrl($rawtag)
    {
        return str_replace('/', '%2F', $rawtag);
    }

    protected function unescapeTagFromUrl($rawtag)
    {
        return str_replace('%2F', '/', $rawtag);
    }
}
?>
