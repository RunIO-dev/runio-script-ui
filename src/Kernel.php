<?php

declare(strict_types=1);

namespace Runio\ScriptUi;

use Runio\ScriptUi\Http\Request;
use Runio\ScriptUi\Http\Response;
use Runio\ScriptUi\Session\FrameworkSession;
use Runio\ScriptUi\Session\Session;
use Runio\ScriptUi\Signal\Stop;

/**
 * Takes a request, decides whether it may come in, runs the tool and builds
 * the response. Everything that protects a tool happens here, before the tool
 * runs: the login check, the form token and the check of where the form came from.
 */
final class Kernel
{
    /** A saved form larger than this is not kept. */
    private const MAX_STATE_BYTES = 262144;

    /** A session remembers the inputs of this many tools. Beyond that the one that was used longest ago is forgotten. */
    private const MAX_STATES = 50;

    /**
     * What one form may carry of what it sent last, how many forms a page may hold, and how many
     * fields all of them together. See unsent(). A form carries the values of its fields a second
     * time, so it may be as large as the rest of the request.
     */
    private const MAX_SENT_BYTES = 16777216;
    private const MAX_FORMS = 50;
    private const MAX_SENT_FIELDS = 500;

    /** A message that waits in the session for the reloaded page is cut to this length. */
    private const MAX_MESSAGE_BYTES = 4096;

    /** Where uploaded files are kept. */
    private readonly UploadFolder $folder;

    /**
     * @param UploadFolder|null $folder where uploaded files are kept. null: the folder the settings name
     */
    public function __construct(
        private readonly Config $config,
        private readonly Session $session,
        ?UploadFolder $folder = null,
    ) {
        $this->folder = $folder ?? new UploadFolder($config->uploads);
    }

    /**
     * Runs one tool given as a callable.
     *
     * @param string|null $selfUrl  the address of this tool, where its form posts to; the request path by default
     * @param string|null $homeUrl  the address of the list of tools, if there is one
     * @param string|null $stateKey what the tool saves is filed under this; the tool id by default
     * @param string|null $file     the script that the web server runs, when the tool is one
     */
    public function handle(
        Request $request,
        string $toolId,
        callable $tool,
        ?string $selfUrl = null,
        ?string $homeUrl = null,
        ?string $stateKey = null,
        ?string $file = null,
    ): Response {
        $page = $this->begin($request, $toolId, $selfUrl, $homeUrl, $stateKey, $file);
        if ($page instanceof Response) {
            return $page;
        }

        $this->execute($page, $tool);

        return $this->finish($page);
    }

    /**
     * Serves a folder of tool files: the list of tools, or the tool the address names.
     *
     * @param string|null $base    null: tools are chosen with "?_tool=id" on the current address.
     *                             A path such as "" or "/admin/tools": tools live at "{base}/{id}",
     *                             and the list at the base as it is written, with or without "/" at its end.
     * @param string|null $webRoot the folder the web server hands files out from by their names,
     *                             when it does that. The list says so when the tools lie in it
     */
    public function serve(Request $request, ToolFinder $finder, ?string $base = null, ?string $webRoot = null): Response
    {
        // First of all: who is asking. Nobody learns which tools exist before that.
        $user = $this->gate($request);
        if ($user instanceof Response) {
            return $user;
        }

        $route = self::route($request, $base);
        if ($route === null) {
            return $this->message(404, 'error.not_found', 'error.no_address');
        }

        if ($route['id'] === null) {
            // The list shows what this user may open, and nothing about the rest.
            $all = $finder->all();
            $open = [];
            foreach ($all as $id => $tool) {
                $may = $this->allows($user['who'], $tool->id);
                if ($may instanceof Response) {
                    return $may;
                }
                if ($may) {
                    $open[$id] = $tool;
                }
            }
            $nonce = self::nonce();

            return new Response(200, Renderer::index(
                $open,
                $route['url'],
                $this->config,
                $user['name'],
                $finder->directory,
                $nonce,
                count($open) < count($all),
                // A web server runs a file of its web root by its name, past this method
                // and its checks. That is said to whoever sets the tools up, and nobody else.
                $webRoot !== null && $this->showsDetails($request) && $finder->liesIn($webRoot),
            ), self::headers($nonce));
        }

        $tool = $finder->find($route['id']);
        if ($tool === null) {
            return $this->message(404, 'error.not_found', 'error.no_tool', [$route['home'], 'page.all_tools']);
        }

        // Before anything of the tool runs, whatever the request is: a page view,
        // a pressed button, a download, or a request of the page script.
        $may = $this->allows($user['who'], $tool->id);
        if ($may instanceof Response) {
            return $may;
        }
        if (!$may) {
            return $this->message(403, 'error.denied', 'error.tool_denied_text', [$route['home'], 'page.all_tools']);
        }

        $page = $this->open($request, $tool->id, $route['url']($tool->id), $route['home'], $user['name'], $tool->id);
        if ($page instanceof Response) {
            return $page;
        }

        $variables = $this->config->variables;
        $this->execute($page, static function () use ($tool, $variables): void {
            self::load($tool->file, $variables);
        });

        return $this->finish($page);
    }

    /**
     * Checks the request and prepares the page. Returns a response instead when
     * the request is refused or already answered (a redirect).
     *
     * @param string|null $file the script that the web server runs, when the tool is one
     */
    public function begin(
        Request $request,
        string $toolId,
        ?string $selfUrl = null,
        ?string $homeUrl = null,
        ?string $stateKey = null,
        ?string $file = null,
    ): Page|Response {
        $user = $this->gate($request);
        if ($user instanceof Response) {
            return $user;
        }

        // The same question as for a tool of a folder, and before anything else too.
        $askedAs = $this->config->allow === null ? $toolId : self::askedAs($toolId, $file);
        $may = $askedAs === null ? false : $this->allows($user['who'], $askedAs);
        if ($may instanceof Response) {
            return $may;
        }
        if (!$may) {
            return $this->message(403, 'error.denied', 'error.tool_denied_text', $homeUrl === null ? null : [$homeUrl, 'page.all_tools']);
        }

        return $this->open($request, $toolId, $selfUrl ?? $request->path, $homeUrl, $user['name'], $stateKey ?? $toolId);
    }

    /** Runs the tool on the page. Whatever the tool does, the page can be finished afterwards. */
    public function execute(Page $page, callable $tool): void
    {
        $previous = Runtime::enter($page, $this);
        $restore = self::quiet($page->debug);
        $page->capture();
        // exit runs none of the blocks below, and this is what notices it.
        $onLeave = new OnLeave(function () use ($page): void {
            $this->afterExit($page);
        });

        try {
            $tool();
        } catch (Stop) {
            // stop() and rerun(): the run ends here, on purpose.
        } catch (\Throwable $error) {
            $page->fail($error);
        } finally {
            // First of all: from here on the page is not the current one any
            // more, whatever happens next. Only exit never gets here.
            Runtime::leave($previous);
            $page->release();
            $restore();
        }
    }

    /**
     * Called whenever execute() is left. When its page is still the current
     * one, the tool ended PHP with exit: the page it drew so far is finished
     * and sent now, and not when PHP shuts down. An application may close its
     * session as the first thing of the shutdown (Symfony does that with PHP's
     * own session), and what the tool keeps would come too late for it.
     */
    private function afterExit(Page $page): void
    {
        if (!Runtime::isCurrent($page)) {
            // The run ended in a normal way. Or a page inside this one was the
            // current one, and that one has answered.
            return;
        }
        // Nothing is current from here on: not for a page around this one, and
        // not for the shutdown of PHP, which would send the page once more.
        Runtime::leave([null, null]);

        try {
            $page->release();
            $response = $this->finish($page);
            $this->persist();
            $response->send();
        } catch (\Throwable $error) {
            // PHP is ending, and nobody is left to catch this.
            error_log('Script UI: the page of a tool that ended PHP could not be sent: ' . self::oneLine($error->getMessage(), 300));
        }
    }

    /**
     * Decides what happens to the warnings and notices PHP prints while a tool runs.
     * They name files and lines, so without debug they only go to the error log.
     * With debug they are shown where they happened, as plain text.
     *
     * @return \Closure():void puts PHP's settings back
     */
    public static function quiet(bool $debug): \Closure
    {
        if (!function_exists('ini_set')) {
            return static function (): void {
            };
        }

        $before = ['html_errors' => ini_set('html_errors', '0')];
        if (!$debug) {
            $before['display_errors'] = ini_set('display_errors', '0');
        }

        return static function () use ($before): void {
            foreach ($before as $name => $value) {
                if ($value !== false) {
                    ini_set($name, $value);
                }
            }
        };
    }

    /**
     * Writes the session of an application now, where it can be told to. For a
     * tool that ended PHP: the application is not there any more to do it, and
     * what the tool keeps would be lost. PHP's own session writes itself.
     */
    public function persist(): void
    {
        if (!$this->session instanceof FrameworkSession) {
            return;
        }

        try {
            $this->session->save();
        } catch (\Throwable $error) {
            // PHP is ending, and the page is still to be sent. It says nothing of this.
            error_log('Script UI: the session of the application could not be saved after a tool ended PHP: ' . self::oneLine($error->getMessage(), 300));
        }
    }

    /** Saves what must be kept and turns the page into a response. */
    public function finish(Page $page): Response
    {
        $failure = $page->failure();

        if ($failure !== null && !$page->debug) {
            error_log(sprintf('Script UI: the tool "%s" failed: %s', $page->toolId, $failure));
        }

        if ($page->isPost) {
            // A run that failed half way must not overwrite what was saved before,
            // and it deletes no file either. Nor does a run that the page started by
            // itself: two windows of one tool would overwrite each other all day long,
            // and a file would be gone without the user having done anything.
            if ($failure === null && !$page->refreshing) {
                $this->saveState($page);
                $page->settleFiles();
            }
            if (!$this->audit($page) && $page->fileToSend() !== null) {
                // Who took which data out is exactly what a log is for. When the entry
                // cannot be written, the file is not handed out.
                $page->withhold(new \RuntimeException('The download could not be written to the log, so the file was not sent.'));
                $failure = $page->failure();
            }
        }

        if ($page->tookOver()) {
            // The tool sent an answer of its own, a file for example. Nothing is added to it.
            return new Response(alreadySent: true);
        }

        $file = $page->fileToSend();
        if ($file !== null && $failure === null) {
            // Saved, never shown: the type is never one a browser runs, nothing may guess
            // another type, and should it be opened in the browser after all, it may do nothing.
            return new Response(200, $file->body, [
                'Content-Type' => $file->type(),
                'Content-Disposition' => $file->disposition(),
                'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; sandbox",
                // The script of the page saves the file itself and reads the name here.
                // A header holds no Arabic, so the name is encoded.
                'X-Script-Ui-Download' => rawurlencode($file->name),
            ] + self::headers());
        }

        if ($page->wantsRerun() && $failure === null) {
            $messages = $page->messages();
            if ($messages !== []) {
                $flash = $this->session->get('flash');
                $flash = is_array($flash) ? $flash : [];
                $flash[$page->stateKey] = array_map(
                    static fn (array $message): array => [
                        'kind' => $message['kind'],
                        'text' => mb_strcut($message['text'], 0, self::MAX_MESSAGE_BYTES, 'UTF-8'),
                    ],
                    array_slice($messages, 0, 20),
                );
                $this->session->set('flash', $flash);
            }

            return new Response(303, '', self::headers() + ['Location' => $page->address()]);
        }

        $status = $failure === null ? 200 : 500;

        if ($page->fragment) {
            // The script of an open page asked. It only needs what goes inside the form.
            return new Response($status, $page->html(), self::headers() + [
                'X-Script-Ui-Fragment' => '1',
                'X-Script-Ui-Title' => rawurlencode(Renderer::title($page, $this->config)),
            ]);
        }

        $nonce = self::nonce();

        return new Response($status, Renderer::tool($page, $this->config, $this->token(), $nonce), self::headers($nonce));
    }

    /**
     * Is this a place for error details and for notes about the setup? By
     * default only where nobody but the developer gets in: no login check, and
     * a request from this computer. With a login check other people use the
     * tools, and "looks local" proves too little.
     */
    private function showsDetails(Request $request): bool
    {
        return $this->config->debug ?? ($this->config->auth === null && Guard::isLocal($request));
    }

    /**
     * Who is asking, or the response that turns them away.
     *
     * "name" is what user() gives a tool: a text. "who" is what the login check
     * returned, as it is. The access check gets that, so that it can ask the
     * application's own user about roles. A login check that only says yes
     * names nobody, and "who" is null then: true is equal to every name in a
     * loose comparison, and no rule should open a tool by that accident.
     *
     * @return array{name: ?string, who: mixed}|Response
     */
    private function gate(Request $request): array|Response
    {
        if ($this->config->auth === null) {
            if (Guard::isLocal($request)) {
                return ['name' => null, 'who' => null];
            }

            return $this->message(403, 'error.local_only', 'error.local_only_text');
        }

        try {
            $result = self::call($this->config->auth, $request);
            // A user object is asked for its name. That runs code of the application
            // too, so it is treated like the login check itself.
            $name = is_object($result) ? self::call(self::nameOf(...), $result) : $result;
        } catch (\Throwable $error) {
            // Never show why to someone who is not logged in.
            error_log('Script UI: the login check failed: ' . $error);

            return $this->message(500, 'error.login_failed', 'error.login_failed_text');
        }

        if ($result === null || $result === false || $result === '' || $result === []) {
            return $this->message(403, 'error.denied', 'error.denied_text');
        }

        $name = match (true) {
            is_string($name) && $name !== '' => $name,
            is_int($name), is_float($name) => (string) $name,
            default => null,
        };

        // Whose session it is, is told by all of the name. A tool and the log
        // get what a page and a line of a log can hold of it.
        $this->claim($name);
        $name = $name === null ? null : mb_substr(mb_scrub($name, 'UTF-8'), 0, 200, 'UTF-8');

        return ['name' => $name, 'who' => $result === true ? null : $result];
    }

    /**
     * What the library keeps in a session belongs to the user who was logged
     * in when it was kept. An application may put another user into the same
     * session: a login without a logout before it leaves the session as it is,
     * in Laravel and in Symfony, and so does one person who acts as another.
     * The inputs, the files, the messages and the token of the one before are
     * not handed on then: the session starts from nothing for the new user.
     *
     * A user is known by the name the login check gives. A login check that
     * names nobody cannot tell users apart. The session keeps a fingerprint of
     * the name and not the name: it may be long, and it may be an address.
     *
     * A session without an owner is a new one, with nothing in it to lose, or
     * one that an older version began. Nobody can say whose inputs that one
     * holds, so it starts from nothing as well.
     */
    private function claim(?string $name): void
    {
        // A fingerprint is never empty, so this is nobody else's.
        $owner = $name === null ? '' : hash('sha256', $name);
        if ($this->session->get('owner') === $owner) {
            return;
        }

        // The files first: the list that names them goes with everything else.
        (new Uploads($this->folder, $this->session, ''))->forgetEverything();
        $this->session->clear();
        $this->session->set('owner', $owner);
    }

    /**
     * What a user object goes by. The user of Symfony says who it is with
     * getUserIdentifier(), and the user of Laravel with getAuthIdentifier(). Both
     * are asked before __toString(): a model of Laravel turns into all of its
     * fields as JSON, which is no name and nothing for a log. So a user that
     * has such a method and no identifier yet stays without a name.
     */
    private static function nameOf(object $user): string|int|null
    {
        foreach (['getUserIdentifier', 'getAuthIdentifier'] as $method) {
            if (method_exists($user, $method) && is_callable([$user, $method])) {
                $name = $user->$method();

                return match (true) {
                    is_string($name), is_int($name) => $name,
                    // The key of a row may be an object of its own, a UUID for example.
                    $name instanceof \Stringable => (string) $name,
                    default => null,
                };
            }
        }

        return $user instanceof \Stringable ? (string) $user : null;
    }

    /**
     * May this user open this tool? The application says, when it gave a check
     * for it. Only a plain yes opens a tool and only a plain no refuses it. Any
     * other answer is a mistake in the check, and a mistake opens nothing: the
     * page says that the check failed, and the error log says why.
     *
     * @return bool|Response the answer, or the page to send instead
     */
    private function allows(mixed $who, string $toolId): bool|Response
    {
        if ($this->config->allow === null) {
            return true;
        }

        try {
            $answer = self::call($this->config->allow, $who, $toolId);
        } catch (\Throwable $error) {
            error_log(sprintf('Script UI: the access check failed for the tool "%s": %s', $toolId, $error));

            return $this->message(500, 'error.access_failed', 'error.access_failed_text');
        }

        if (!is_bool($answer)) {
            error_log(sprintf(
                'Script UI: the access check has to answer true or false. For the tool "%s" it answered %s. Nobody is let in.',
                $toolId,
                self::describeAnswer($answer),
            ));

            return $this->message(500, 'error.access_failed', 'error.access_failed_text');
        }

        return $answer;
    }

    /**
     * A wrong answer of the access check, for the error log: short, on one line,
     * and with its type, since 1 and "1" and true look alike otherwise.
     */
    private static function describeAnswer(mixed $answer): string
    {
        if ($answer === null) {
            return 'null';
        }

        if (is_int($answer) || is_float($answer)) {
            return var_export($answer, true) . ' (' . get_debug_type($answer) . ')';
        }

        if (is_string($answer)) {
            return '"' . self::oneLine($answer, 60) . '" (string)';
        }

        return 'a value of the type ' . get_debug_type($answer);
    }

    /** A text that may come from anywhere, made fit for one line of the error log. */
    private static function oneLine(string $text, int $length): string
    {
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub($text, 'UTF-8'));
        $short = mb_substr($text, 0, $length, 'UTF-8');

        return $short . ($short === $text ? '' : '…');
    }

    /**
     * The name under which the access check is asked about a script on its own:
     * the one its file would have as a tool of a folder ("my_report" for
     * my_report.php). Rules are written with those names, and the name a page
     * goes by is made for other things ("my-report").
     *
     * null: no rule can know this script, so it stays closed. That is a file
     * name that no tool of a folder can have, or a file that is not there: a
     * web server may hand over more of the address than the name of the script.
     */
    private static function askedAs(string $toolId, ?string $file): ?string
    {
        if ($file === null) {
            // A tool that is a function and not a file. Its id is all there is to ask about.
            $id = ToolFinder::idOf($toolId . '.php');
            if ($id === null) {
                error_log(sprintf(
                    'Script UI: the tool "%s" was not opened. Where an access check is set, the id of a tool has to be made of lower-case letters, digits, "-" and "_", like the file name of a tool in a folder. The check is asked about that id.',
                    self::oneLine($toolId, 200),
                ));
            }

            return $id;
        }

        if (!is_file($file)) {
            error_log(sprintf(
                'Script UI: the script "%s" was not opened. The web server named a file that is not there, so the access check cannot be asked about it.',
                self::oneLine($file, 200),
            ));

            return null;
        }

        $id = ToolFinder::idOf(basename($file));
        if ($id === null) {
            error_log(sprintf(
                'Script UI: the script "%s" was not opened. Where an access check is set, the file name of a script has to be made of lower-case letters, digits, "-" and "_", and end in ".php", like that of a tool in a folder. The check is asked about that name.',
                self::oneLine(basename($file), 200),
            ));
        }

        return $id;
    }

    private function open(Request $request, string $toolId, string $selfUrl, ?string $homeUrl, ?string $user, string $stateKey): Page|Response
    {
        if (!in_array($request->method, ['GET', 'HEAD', 'POST'], true)) {
            return $this->message(405, 'error.method', 'error.method_text', null, ['Allow' => 'GET, HEAD, POST']);
        }

        $token = $this->token();
        $isPost = $request->method === 'POST';

        if ($isPost && $request->post === [] && $request->files === []) {
            // PHP throws a request away that is larger than it takes: no field and no
            // file of it arrives, and the token is gone with them. Saying "the page has
            // expired" would send the user round in circles.
            $limit = $this->folder->bodyLimit();
            if ($limit !== null && $request->contentLength !== null && $request->contentLength > $limit) {
                return $this->message(413, 'error.too_large', 'error.too_large_text', [$selfUrl, 'error.too_large_link']);
            }
        }

        if ($isPost) {
            $sent = $request->post['_token'] ?? null;
            $crossSite = strtolower((string) $request->header('sec-fetch-site')) === 'cross-site';

            if (!is_string($sent) || !hash_equals($token, $sent) || $crossSite) {
                return $this->message(419, 'error.expired', 'error.expired_text', [$selfUrl, 'error.expired_link']);
            }
        }

        $states = $this->session->get('state');
        $states = is_array($states) ? $states : [];

        if (!$isPost && isset($request->query['_reset'])) {
            // Only the link on the page itself carries the right code. A link on
            // another site can bring the browser here, but it forgets nothing.
            $code = $request->query['_reset'];
            if (is_string($code) && hash_equals(self::resetCode($token, $stateKey), $code)) {
                unset($states[$stateKey]);
                $this->session->set('state', $states);
                $this->takeMessages($stateKey);
                (new Uploads($this->folder, $this->session, $stateKey))->forgetAll();
            }

            return new Response(303, '', self::headers() + ['Location' => $selfUrl]);
        }

        $saved = $states[$stateKey] ?? [];
        $saved = is_array($saved) && self::savedAt($saved, $selfUrl) ? $saved : [];
        // No run of the tool saved this, only a report of the page script. See noteLayout().
        $noRun = $saved === [] || isset($saved['_no_run']);
        unset($saved['_route'], $saved['_no_run']);

        if ($isPost && $request->header('x-script-ui') === 'layout') {
            return $this->noteLayout($states, $stateKey, $saved, $noRun, $request->post, $selfUrl);
        }

        // The page script asks, and only needs what goes inside the form. It says
        // "refresh" when it started the run by itself, because the tool called
        // refresh(). After rerun() it comes back with the same word, to read the page.
        $kind = $request->header('x-script-ui');
        $fragment = $kind === 'fragment' || $kind === 'refresh';

        // Nobody asked for this run. It brings no file and it presses nothing: no
        // button, no header of a table, no "remove" of a file. Whatever the request says.
        $refreshing = $isPost && $kind === 'refresh';

        $uploads = new Uploads($this->folder, $this->session, $stateKey, $isPost && !$refreshing ? $request->files : []);

        $drafts = [];
        if ($isPost) {
            $in = $request->post;
            if ($refreshing) {
                unset($in['_click']);
            }
            // A form that was not sent goes on with what it sent last. What the
            // user changed in it since is only shown. See unsent().
            [$in, $drafts] = self::unsent($in);
            $linked = [];
            $carried = [];
            // A file that arrives or is taken away is a changed input too: a table
            // that shows what is in the file starts again at its first page.
            // Without a run that kept its inputs there is nothing to compare the form with.
            $inputsChanged = (!$noRun && self::inputsChanged($saved, $in))
                || $uploads->brought()
                || (is_string($in['_click'] ?? null) && preg_match('/:remove:[0-9a-f]{32}$/D', $in['_click']) === 1);
        } else {
            [$in, $linked] = self::prefill($saved, $request->query);
            $carried = $this->takeMessages($stateKey);
            $inputsChanged = $linked !== [];
        }

        return new Page(
            $toolId,
            $isPost,
            $in,
            $user,
            $this->showsDetails($request),
            $selfUrl,
            $homeUrl,
            $carried,
            $fragment,
            $stateKey,
            $linked,
            $this->config->language,
            $this->config->texts,
            $inputsChanged,
            $this->secret(),
            $uploads,
            $refreshing,
            $drafts,
        );
    }

    /**
     * Puts back what each form on the page sent when its button was last
     * pressed, in place of what the user changed in it since. Every form carries
     * that in a hidden field of its own: "_sent[form key]", a JSON object with the
     * value of each field ("v", null for one that sends nothing) and the tick
     * fields that were on the page ("s"). The form whose button was pressed in
     * this run is left as it was sent.
     *
     * What the hidden field says is trusted no more than any other field: every
     * input reads it again with its own checks. It can only name plain fields,
     * as a link can, so it never presses a button or ticks a row of a table.
     *
     * @param array<array-key,mixed> $form what the browser sent
     *
     * @return array{array<array-key,mixed>, array<array-key,mixed>} what the tool reads, and what the browser
     *                                                               sent for each field that was put back: its
     *                                                               value by its name, and under "_seen" whether
     *                                                               the browser named it as a tick field on the page
     */
    private static function unsent(array $form): array
    {
        $sent = $form['_sent'] ?? null;
        unset($form['_sent']);
        if (!is_array($sent)) {
            return [$form, []];
        }

        $click = is_string($form['_click'] ?? null) ? $form['_click'] : '';
        $drafts = [];
        // Which tick fields were on the page: the browser's word for the fields of no form,
        // and the word of each form for its own.
        $seen = array_fill_keys(array_filter(is_array($form['_seen'] ?? null) ? $form['_seen'] : [], is_string(...)), true);
        $forms = 0;

        foreach ($sent as $key => $json) {
            if ((string) $key === $click || !is_string($json) || strlen($json) > self::MAX_SENT_BYTES || ++$forms > self::MAX_FORMS) {
                continue;
            }
            $kept = json_decode($json, true, 4);
            $values = is_array($kept) ? ($kept['v'] ?? null) : null;
            if (!is_array($values) || ($values !== [] && array_is_list($values)) || count($values) > self::MAX_SENT_FIELDS) {
                continue;
            }
            $ticks = is_array($kept['s'] ?? null) ? array_fill_keys(array_filter(array_slice($kept['s'], 0, self::MAX_SENT_FIELDS), is_string(...)), true) : [];

            foreach ($values as $name => $value) {
                $name = (string) $name;
                if ($name === '' || $name[0] === '_' || !Keys::isValid($name) || !self::fitsAField($value) || count($drafts) >= self::MAX_SENT_FIELDS) {
                    continue;
                }

                $drafts[$name] = $form[$name] ?? null;
                if ($value === null) {
                    unset($form[$name]);
                } else {
                    $form[$name] = $value;
                }

                // An unticked box sends nothing. Whether it was on the page, the marker says.
                $drafts['_seen'][$name] = isset($seen[$name]);
                if (isset($ticks[$name])) {
                    $seen[$name] = true;
                } else {
                    unset($seen[$name]);
                }
            }
        }

        if ($drafts !== []) {
            $form['_seen'] = array_map(strval(...), array_keys($seen));
        }

        return [$form, $drafts];
    }

    /** What a form may carry for one field: nothing, a text, or a plain list of texts. */
    private static function fitsAField(mixed $value): bool
    {
        if ($value === null || is_string($value)) {
            return true;
        }

        return is_array($value) && array_is_list($value) && count($value) <= 500 && array_filter($value, is_string(...)) === $value;
    }

    /**
     * Did the user change an input of the tool since the last run? A table asks:
     * when a changed input gives it other rows, it starts again at its first page.
     *
     * Only the fields of the tool count, not what the library keeps in the form
     * (ticked rows, the page of a table). Without a saved run there is nothing to
     * compare with, and the answer is no.
     *
     * @param array<array-key,mixed> $saved what the last run of this tool kept
     * @param array<array-key,mixed> $form  what the browser sent now
     */
    private static function inputsChanged(array $saved, array $form): bool
    {
        if ($saved === []) {
            return false;
        }

        foreach ($saved + $form as $name => $unused) {
            $name = (string) $name;
            if ($name === '' || $name[0] === '_') {
                continue;
            }

            // An unticked box is not sent at all, and it is not kept either.
            if (self::sameLineBreaks($saved[$name] ?? '') !== self::sameLineBreaks($form[$name] ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * A browser sends the line breaks of a text of several lines as "\r\n". The
     * page keeps them as "\n". Both are the same text.
     */
    private static function sameLineBreaks(mixed $value): mixed
    {
        if (is_array($value)) {
            // The ticked options of a field that takes several values.
            return array_map(self::sameLineBreaks(...), $value);
        }

        return is_string($value) ? str_replace(["\r\n", "\r"], "\n", $value) : $value;
    }

    /**
     * Was this saved by the tool at this address? Two tools can share a script and
     * a path and differ only in the query string (index.php?page=refund and
     * index.php?page=customers). What one of them saved is never shown to the other.
     *
     * @param array<array-key,mixed> $saved
     */
    private static function savedAt(array $saved, string $selfUrl): bool
    {
        $route = $saved['_route'] ?? '';
        if (!is_string($route) || $route === '') {
            return true;
        }

        parse_str($route, $wanted);
        parse_str((string) parse_url($selfUrl, PHP_URL_QUERY), $present);

        foreach ($wanted as $name => $value) {
            if (!array_key_exists($name, $present) || $present[$name] !== $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * What the "Reset" link of a page carries. It is made from the form token,
     * which never leaves the form, so the code can sit in an address safely.
     */
    public static function resetCode(string $token, string $stateKey): string
    {
        return substr(hash_hmac('sha256', 'reset:' . $stateKey, $token), 0, 24);
    }

    /**
     * Lets a link fill in fields: "?customer-email=ava@example.com", and for a
     * field that takes several values "?status[]=paid&status[]=shipped".
     * Only plain fields can be set this way. Names that start with an underscore
     * belong to the library, so a link can never press a button or tick a table row.
     * What a link fills in is used for this page view only; it is not saved.
     *
     * @param array<array-key,mixed> $saved
     * @param array<array-key,mixed> $query
     *
     * @return array{array<array-key,mixed>, array<array-key,true>} the bag, and the names that came from the link
     */
    private static function prefill(array $saved, array $query): array
    {
        $linked = [];
        $count = 0;
        foreach ($query as $name => $value) {
            $name = (string) $name;
            if ($name === '' || $name[0] === '_' || !self::fitsALink($value) || ++$count > 50) {
                continue;
            }
            $saved[$name] = $value;
            $linked[$name] = true;
        }

        return [$saved, $linked];
    }

    /**
     * What a link may put into one field: a text, or a plain list of texts. Both
     * are limited to what an address can reasonably carry.
     */
    private static function fitsALink(mixed $value): bool
    {
        if (is_string($value)) {
            return strlen($value) <= 2000;
        }
        if (!is_array($value) || !array_is_list($value) || count($value) > 100) {
            return false;
        }

        $bytes = 0;
        foreach ($value as $item) {
            if (!is_string($item)) {
                return false;
            }
            $bytes += strlen($item);
        }

        return $bytes <= 2000;
    }

    /**
     * Messages that the run before rerun() left for this page view.
     *
     * @return array<array-key,mixed>
     */
    private function takeMessages(string $stateKey): array
    {
        $flash = $this->session->get('flash');
        if (!is_array($flash) || !isset($flash[$stateKey])) {
            return [];
        }

        $messages = $flash[$stateKey];
        unset($flash[$stateKey]);
        $this->session->set('flash', $flash);

        return is_array($messages) ? $messages : [];
    }

    /**
     * The page script reports how the user left the parts of a page that open and
     * close. The browser opens and closes them without a request, so no run of the
     * tool would tell the server. This keeps what the report says with the saved
     * inputs of the tool, and runs nothing.
     *
     * @param array<array-key,mixed> $states what every tool of the session saved
     * @param array<array-key,mixed> $saved  what this tool saved, at this address
     * @param bool                   $noRun  nothing was saved by a run of the tool yet
     * @param array<array-key,mixed> $form   what the page script sent
     */
    private function noteLayout(array $states, string $stateKey, array $saved, bool $noRun, array $form, string $selfUrl): Response
    {
        $reported = Page::layout($form);

        if ($reported !== []) {
            foreach ($reported as $name => $parts) {
                // What the report names is as it says. What it does not name stays as it was.
                $saved[$name] = $parts + (is_array($saved[$name] ?? null) ? $saved[$name] : []);
            }
            // Many reports with made-up names add up to no more than one form could hold.
            $saved = Page::layout($saved) + $saved;

            if ($noRun) {
                $saved['_no_run'] = '1';
            }

            // The page script posts to the address of the form, like the form itself.
            $route = (string) parse_url($selfUrl, PHP_URL_QUERY);

            // A report must never cost the user their saved inputs. One that would
            // make the whole more than a session keeps for a tool is dropped. The
            // form still carries what it said, and the next run saves it.
            if (strlen(serialize($saved + ['_route' => $route])) <= self::MAX_STATE_BYTES) {
                $this->store($states, $stateKey, $saved, $route);
            }
        }

        return new Response(204, '', self::headers());
    }

    private function saveState(Page $page): void
    {
        $states = $this->session->get('state');

        $this->store(is_array($states) ? $states : [], $page->stateKey, $page->state(), (string) parse_url($page->address(), PHP_URL_QUERY));
    }

    /**
     * Files what a tool keeps for its next page view.
     *
     * @param array<array-key,mixed> $states what every tool of the session saved
     * @param array<array-key,mixed> $state  what this tool keeps
     * @param string                 $route  the query string of the address that saves it
     */
    private function store(array $states, string $stateKey, array $state, string $route): void
    {
        // Remember which address saved this. See savedAt().
        if ($state !== [] && $route !== '') {
            $state['_route'] = $route;
        }

        if (strlen(serialize($state)) > self::MAX_STATE_BYTES) {
            // Ticked rows are the one thing that grows by the thousand without
            // anybody typing. They go first, so that the inputs can stay.
            unset($state['_sel'], $state['_kept']);
        }

        // Taken out and put back, the tool that was used last stands at the end.
        unset($states[$stateKey]);
        if ($state !== [] && strlen(serialize($state)) <= self::MAX_STATE_BYTES) {
            $states[$stateKey] = $state;
        }

        // A script that the web server runs directly is filed under its path, and a
        // web server takes any path behind a script. Without a limit somebody who is
        // logged in could fill their session with one saved form for every path.
        if (count($states) > self::MAX_STATES) {
            // The names stay as they are: a tool can be called "2024".
            $states = array_slice($states, -self::MAX_STATES, null, true);
        }

        $this->session->set('state', $states);
    }

    /**
     * Tells the log callback which button was pressed, by whom and with which inputs.
     *
     * @return bool false when there was something to log and the callback failed: it threw, or it returned false
     */
    private function audit(Page $page): bool
    {
        $action = $page->action();
        if ($action === null || $this->config->log === null) {
            return true;
        }

        try {
            $written = self::call($this->config->log, [
                'time' => date(DATE_ATOM),
                'user' => $page->user,
                'tool' => $page->toolId,
                'action' => $action['label'],
                'key' => $action['key'],
                'confirmed' => $action['confirmed'],
                // For a button in a row of a table: the id of that row, or its place ("#3") when it has none.
                'row' => $action['row'],
                'inputs' => $page->values(),
                'error' => $page->failure()?->getMessage(),
                // What the page said is wrong with its inputs: the messages by the key of
                // their field. A press that found something wrong has usually not done its work.
                'field_errors' => $page->fieldErrors(),
                // For a download: which file, and how large. No size means the file could not be made.
                'download' => $action['file'] === null ? null : [
                    'file' => $action['file'],
                    'bytes' => $page->fileToSend() === null ? null : strlen($page->fileToSend()->body),
                ],
            ]);

            if ($written === false) {
                // What file_put_contents() and many loggers answer when nothing was written.
                error_log(sprintf('Script UI: the log callback returned false for "%s" in the tool "%s".', $action['label'], $page->toolId));

                return false;
            }

            return true;
        } catch (\Throwable $error) {
            error_log(sprintf('Script UI: the log callback failed for "%s" in the tool "%s": %s', $action['label'], $page->toolId, $error));

            return false;
        }
    }

    /**
     * Which tool an address means.
     *
     * @return array{id: ?string, home: string, url: \Closure(string):string}|null null when the address is not ours
     */
    private static function route(Request $request, ?string $base): ?array
    {
        $path = $request->path;

        if ($base === null) {
            $id = $request->query['_tool'] ?? '';
            if (!is_string($id)) {
                return null;
            }

            return [
                'id' => $id === '' ? null : $id,
                'home' => $path,
                'url' => static fn (string $toolId): string => $path . '?_tool=' . rawurlencode($toolId),
            ];
        }

        // The list is at the base as it was written: "/admin/tools" for a route of
        // an application, "/admin/tools/" for a folder that a web server serves.
        // An application or a web server leads the other spelling there with a
        // redirect of its own. Here both spellings show the list.
        $slash = str_ends_with($base, '/');
        $base = trim($base, '/');
        $base = $base === '' ? '' : '/' . $base;

        if ($base !== '' && $path !== $base && !str_starts_with($path, $base . '/')) {
            return null;
        }

        $rest = trim(substr($path, strlen($base)), '/');
        if (str_contains($rest, '/')) {
            return null;
        }

        return [
            'id' => $rest === '' ? null : $rest,
            'home' => $base === '' || $slash ? $base . '/' : $base,
            'url' => static fn (string $toolId): string => $base . '/' . rawurlencode($toolId),
        ];
    }

    /**
     * Calls a callback of the application. Whatever it prints is thrown away:
     * nothing may reach the browser before the page and its headers do.
     */
    private static function call(\Closure $callback, mixed ...$arguments): mixed
    {
        $level = ob_get_level();
        ob_start();

        try {
            return $callback(...$arguments);
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    /**
     * Runs a tool file: self::load($file, $variables).
     *
     * The tool sees the variables the application gave it and nothing else. So
     * this function names no parameters, which would be variables of the tool
     * too. The names were checked when the tools were set up: see Config.
     */
    private static function load(): void
    {
        extract(func_get_arg(1), EXTR_SKIP);

        require func_get_arg(0);
    }

    private function token(): string
    {
        $token = $this->session->get('csrf');

        if (!is_string($token) || preg_match('/^[0-9a-f]{64}$/D', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $this->session->set('csrf', $token);
        }

        return $token;
    }

    /**
     * A secret that stays on the server. A table makes with it what its form
     * carries about rows, so that the form says nothing about them. The form token
     * cannot do that job: every page shows it.
     */
    private function secret(): string
    {
        $secret = $this->session->get('secret');

        if (!is_string($secret) || preg_match('/^[0-9a-f]{64}$/D', $secret) !== 1) {
            $secret = bin2hex(random_bytes(32));
            $this->session->set('secret', $secret);
        }

        return $secret;
    }

    /**
     * A page that only says something. Heading, text and the text of the link are ids of built-in texts.
     *
     * @param array{string, string}|null $link    address and text id of a link to offer
     * @param array<string,string>       $headers more headers for this response
     */
    private function message(int $status, string $heading, string $text, ?array $link = null, array $headers = []): Response
    {
        $nonce = self::nonce();
        $texts = $this->config->builtInTexts();

        return new Response(
            $status,
            Renderer::message(
                $texts->get($heading),
                $texts->get($text),
                $this->config,
                $nonce,
                $link === null ? null : [$link[0], $texts->get($link[1])],
            ),
            self::headers($nonce) + $headers,
        );
    }

    private static function nonce(): string
    {
        return base64_encode(random_bytes(18));
    }

    /**
     * Headers for every response. The policy allows nothing from other sites, and
     * only the one style block and the one script that carry this response's nonce.
     *
     * @return array<string,string>
     */
    private static function headers(?string $nonce = null): array
    {
        $policy = "default-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; connect-src 'self'; img-src 'self' data:";
        if ($nonce !== null) {
            $policy .= "; style-src 'nonce-" . $nonce . "'; script-src 'nonce-" . $nonce . "'";
        }

        return [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => $policy,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Cache-Control' => 'no-store',
        ];
    }
}
