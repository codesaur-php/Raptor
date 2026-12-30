<?php

namespace Dashboard;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Container\ContainerInterface;

use codesaur\Template\FileTemplate;

use Dashboard\Authentication\User;
use Dashboard\Log\Logger;

/**
 * Class Controller
 *
 * Raptor Framework-ийн бүх Controller ангийн үндсэн суурь.
 *
 * Энэ анги нь дараах чухал боломжуудыг нийтлэг байдлаар хангана:
 *
 *  ----------------------------------------------------------------
 *  PDO холболт (DB access)
 *  Нэвтэрсэн хэрэглэгчийн мэдээлэл (User объект)
 *  RBAC эрх шалгах (isUser / isUserCan гэх мэт)
 *  Route линк үүсгэх (generateRouteLink)
 *  Localization (text(), getLanguageCode())
 *  Template рендерлэх тусгай wrapper (template)
 *  JSON response (respondJSON)
 *  Redirect хийх (redirectTo)
 *  Log (log()) - системийн протокол хөтлөх
 *  ----------------------------------------------------------------
 *
 * Raptor-ийн бүх Controller-ууд энэ ангийг өргөтгөснөөр
 * дээрх боломжуудыг нэг мөр ашиглах боломжтой болдог.
 *
 * --------------------------------------------------------------
 * PDO холболт хэрхэн ирдэг вэ?
 * --------------------------------------------------------------
 *  Dashboard\Controller нь:
 *
 *      use \codesaur\DataObject\PDOTrait;
 *
 *  гэдэг trait-ийг ашигладаг. PDOTrait нь `$pdo` шинж чанарыг
 *  controller-ийн объект дээр үүсгэж өгдөг.
 *
 *  Application-ий entry point (одоогоор public_html/index.php) нь
 *  хүсэлт бүрд:
 *
 *      $pdo     = \Dashboard\DatabaseConnection::connect();
 *      $request = $request->withAttribute('pdo', $pdo);
 *
 *  гэж нэг л удаа PDO үүсгэж, PSR-7 ServerRequest дотор `pdo`
 *  attribute-ийг суулгаж Application руу дамжуулдаг.
 *
 *  Controller нь __construct() нь:
 *
 *      $this->pdo = $request->getAttribute('pdo');
 *
 *  хэлбэрээр автоматаар авч `$this->pdo` болгон тохируулдаг.
 *
 * --------------------------------------------------------------
 * Баазтай ажиллах хоёр адил хүчинтэй арга
 * --------------------------------------------------------------
 *  $this->pdo автоматаар бэлэн болсон тул энэ Controller-оос удамшсан
 *  бүх контроллер баазтай дараах хоёр аргын алинаар нь ч ажиллаж болно.
 *  Хоёул жигд хүчинтэй - нэг нь нөгөөгөө орлох гэсэн зүйл биш, тухайн
 *  ажилдаа тохирхыг нь сонгоно:
 *
 *   1) new Model(...) - бүтэцлэгдсэн CRUD, column schema, localization
 *      шаардлагатай үед тохиромжтой. Model бүр $this->pdo-гоор шууд
 *      найдвартай холбогдоно:
 *          new UsersModel($this->pdo)
 *          new Roles($this->pdo)
 *          (new OrganizationModel($this->pdo))->getRows()
 *
 *   2) PDOTrait шууд - Controller нь PDOTrait-ийг өөрөө use хийдэг тул
 *      яг Model шиг доорх method-ууд controller дээр бэлэн байна:
 *
 *          $this->prepare($sql)     - SQL statement бэлтгэх (PDOStatement буцаана)
 *          $this->query($sql)       - бэлтгэлгүй SELECT-г шууд гүйцэтгэх
 *          $this->exec($sql)        - DDL/DML (CREATE, UPDATE ...)-г шууд гүйцэтгэх
 *          $this->quote($string)    - драйверт тохирсон escape
 *          $this->hasTable($table)  - хүснэгт байгаа эсэхийг шалгах
 *          $this->getDriverName()   - идэвхтэй драйвер (mysql | pgsql)
 *
 *      Жишээ:
 *          $stmt = $this->prepare('SELECT id FROM users WHERE email=:email');
 *          $stmt->bindValue(':email', $email);
 *          $stmt->execute();
 *
 * @package Dashboard
 */
abstract class Controller extends \codesaur\Http\Application\Controller
{
    use \codesaur\DataObject\PDOTrait;

    /**
     * Controller constructor.
     *
     * ServerRequest объект дотор хадгалсан PDO instance-ийг
     * татаж авч $this->pdo хувьсагчид онооно.
     *
     * @param ServerRequestInterface $request
     */
    public function __construct(ServerRequestInterface $request)
    {
        parent::__construct($request);

        $this->pdo = $request->getAttribute('pdo');
    }

    /**
     * Нэвтэрсэн хэрэглэгчийн объект (User) авах.
     *
     * Хэрэв хэрэглэгч нэвтрээгүй бол null буцаана.
     *
     * @return User|null
     */
    public final function getUser(): ?User
    {
        return $this->getAttribute('user');
    }

    /**
     * Нэвтэрсэн хэрэглэгчийн ID авах.
     *
     * Хэрэв хэрэглэгч нэвтрээгүй бол null буцаана.
     *
     * @return int|null
     */
    public final function getUserId(): ?int
    {
        return $this->getUser()?->profile['id'];
    }

    /**
     * Хэрэглэгч нэвтэрсэн эсэхийг шалгах.
     *
     * @return bool
     */
    public final function isUserAuthorized(): bool
    {
        return $this->getUser() instanceof User;
    }

    /**
     * Хэрэглэгч тодорхой RBAC дүр (role)-тэй эсэх.
     *
     * @param string $role
     * @return bool
     */
    public final function isUser(string $role): bool
    {
        return $this->getUser()?->is($role) ?? false;
    }

    /**
     * Хэрэглэгч тодорхой RBAC permission-тэй эсэх.
     *
     * @param string $permission
     * @return bool
     */
    public final function isUserCan(string $permission): bool
    {
        return $this->getUser()?->can($permission) ?? false;
    }

    /**
     * Програмын суурин (subdirectory) замыг буцаана.
     * Apache + Nginx аль алинд зөв ажиллана.
     *
     * @return string
     */
    protected final function getScriptPath(): string
    {
        $script_path = \dirname($this->getRequest()->getServerParams()['SCRIPT_NAME']);
        return ($script_path === '\\' || $script_path === '/' || $script_path === '.') ? '' : $script_path;
    }

    /**
     * Веб үндэс хавтасыг тодорхойлох.
     *
     * @return string
     */
    protected final function getDocumentRoot(): string
    {
        return \dirname($this->getRequest()->getServerParams()['SCRIPT_FILENAME']);
    }

    /**
     * Амьд Application-ийн mount path-ийг буцаана (жишээ: '/dashboard' эсвэл '').
     *
     * @return string
     */
    protected function getMountPath(): string
    {
        return $this->getAttribute('application')?->getMountPath() ?? '';
    }

    /**
     * Route нэр болон параметр ашиглан URL үүсгэх.
     *
     * @param string $routeName   Route name
     * @param array  $params      Dynamic parameters
     * @param bool   $is_absolute Absolute URL үүсгэх эсэх
     * @param string $default     Алдаа гарвал буцаах URL
     *
     * @return string
     */
    public final function generateRouteLink(
        string $routeName,
        array $params = [],
        bool $is_absolute = false,
        string $default = '#'
    ): string {
        try {
            $route_path = $this->getAttribute('application')->generate($routeName, $params);
            $pattern = $this->getScriptPath() . $route_path;

            if (!$is_absolute) {
                return $pattern;
            }

            return (string) $this->getRequest()->getUri()->withPath($pattern);
        } catch (\Throwable $e) {
            if (CODESAUR_DEVELOPMENT) {
                \error_log($e->getMessage());
            }
            return $default;
        }
    }

    /**
     * HTTP Response Code-г header-аар тохируулах.
     *
     * Энэ функц нь зөвхөн стандарт HTTP статус кодын мужид (RFC 9110-ийн
     * дагуу 100-599) багтах үед л `http_response_code()`-г дуудах бөгөөд
     * дараах тохиолдолд ямар ч үйлдэл хийгдэхгүй:
     *
     *   - Header аль хэдийн илгээгдсэн бол
     *   - Код тоон утга биш, эсвэл 200 (OK, default) бол
     *   - 100-599 мужаас гадуур, стандарт бус HTTP статус бол
     *
     * Өөрөөр хэлбэл, **стандарт бус HTTP код илгээгдэхээс сэргийлж юу ч хийхгүйгээр шууд буцна.**
     *
     * @param int|string $code  HTTP статус код
     * @return void
     */
    protected function headerResponseCode(int|string $code)
    {
        if (\headers_sent() || !\is_numeric($code)) {
            return; // үйлдэл хийхгүй
        }

        // Стандарт HTTP статус кодын муж нь 100-599 (RFC 9110). Default 200-г
        // дахин оноох шаардлагагүй тул алгасна.
        $intcode = (int) $code;
        if ($intcode !== 200 && $intcode >= 100 && $intcode <= 599) {
            \http_response_code($intcode);
        }
    }

    /**
     * Системд идэвхтэй байгаа localization (хэлний) code-г буцаана.
     *
     * Анхаар: LocalizationMiddleware нь request объектын attributes дунд
     * 'localization' нэртэй массивыг inject хийгээгүй тохиолдолд
     * хоосон string ('') буцна. Энэ нь хэл тодорхойлоогүй гэсэн үг.
     *
     * @return string  Хэлний код (жишээ: 'mn', 'en', 'pl') эсвэл ''
     */
    public final function getLanguageCode(): string
    {
        return $this->getAttribute('localization')['code'] ?? '';
    }

    /**
     * Системд бүртгэлтэй бүх хэлний жагсаалтыг буцаана.
     *
     * Анхаар: LocalizationMiddleware ажиллаагүй бол 'localization'
     * attribute байхгүй тул хоосон массив [] буцна.
     *
     * @return array  Хэлний жагсаалт (code, name г.м) эсвэл []
     */
    public final function getLanguages(): array
    {
        return $this->getAttribute('localization')['language'] ?? [];
    }

    /**
     * Session дахь хэлний кодыг солих.
     *
     * LocalizationMiddleware дараагийн request дээр энэ утгыг уншина.
     *
     * @param string $code Хэлний код (mn, en, ...)
     */
    protected final function setLanguageCode(string $code): void
    {
        $key = $this->getAttribute('localization')['session_key'] ?? null;
        if ($key !== null) {
            $_SESSION[$key] = $code;
        }
    }

    /**
     * Localization key-г орчуулаад буцаах.
     *
     * Анхаар: LocalizationMiddleware нь орчуулгын текстүүдийг
     * request attributes -> ['localization']['text'] массивт inject хийгээгүй бол
     * тухайн текст олдохгүй бөгөөд:
     *   -> $default утга эсвэл {key} форматаар буцна
     *
     *   - Хөгжүүлэлтийн горимд (CODESAUR_DEVELOPMENT = true)
     *       -> "TEXT NOT FOUND: key" гэж system лог руу бичнэ
     *
     * @param string $key       Орчуулгын түлхүүр
     * @param mixed  $default   Түлхүүр олдохгүй үед буцах утга
     * @return string           Орчуулсан текст эсвэл default
     */
    public final function text($key, $default = null): string
    {
        if (isset($this->getAttribute('localization')['text'][$key])) {
            return $this->getAttribute('localization')['text'][$key];
        }

        if (CODESAUR_DEVELOPMENT) {
            \error_log("TEXT NOT FOUND: $key");
        }

        return $default ?? '{' . $key . '}';
    }

    /**
     * Template рендерлэх тусгай wrapper.
     *
     * Энэ функц нь FileTemplate объектыг үүсгээд түүнд нийтлэг хувьсагчдыг
     * автоматаар дамжуулна. Үүнд:
     *
     *   - user             -> Нэвтэрсэн хэрэглэгчийн объект (User)
     *   - index            -> Системийн суурин зам (script path)
     *   - localization     -> Хэл / орчуулгын мэдээлэл
     *   - request          -> Одоогийн хүсэлтийн URL зам
     *
     * Эдгээр бүх өгөгдөл нь PSR-7 стандартын дагуу
     * ServerRequestInterface::getAttribute() API-г ашиглан
     * middleware нь (LocalizationMiddleware, JWTAuthMiddleware гэх мэт)
     * request attributes дээр inject хийгдсэн байдаг.
     *
     * Мөн дараах function-үүдийг бүртгэж өгнө:
     *   - {{ text('key') }}           -> Localization орчуулга
     *   - {{ link('route', params) }} -> Route name ашиглан URL үүсгэх
     *
     * @param string $template  Рендерлэх template файл
     * @param array  $vars      Template-д дамжуулах нэмэлт хувьсагчид
     *
     * @return FileTemplate
     */
    public function template(string $template, array $vars = []): FileTemplate
    {
        $tmplte = new FileTemplate($template, $vars);

        // PSR-7 request attributes-ээс дамжиж ирсэн өгөгдлүүд
        $tmplte->set('user', $this->getUser());
        $tmplte->set('index', $this->getScriptPath());
        $tmplte->set('localization', $this->getAttribute('localization'));

        // CSRF token-г session-аас уншиж <meta>-д өгнө (login дээр үүсдэг).
        // Нэвтэрсэн dashboard хэрэглэгчид token байхгүй бол (хуучин session) энд
        // үүсгэнэ - SessionMiddleware-ийн needsWrite нь яг тэр үед session-г
        // writable байлгадаг тул эрт-хаах оновчлолд нөлөөлөхгүй.
        if ($this->isUserAuthorized()
            && empty($_SESSION['CSRF_TOKEN'])
            && \session_status() === \PHP_SESSION_ACTIVE
        ) {
            $_SESSION['CSRF_TOKEN'] = \bin2hex(\random_bytes(32));
        }
        $tmplte->set('csrf_token', $_SESSION['CSRF_TOKEN'] ?? '');

        // WAF body-encoding флаг (<meta name="waf-body-encoding">). true үед
        // csrfFetch нь form талбаруудыг base64-аар кодолж mod_security WAF-ийн
        // body-inspection-ийг тойрно. RAPTOR_WAF_BODY_ENCODING env-ээр удирдана
        // (default асаалттай). Entry point-ийн Dotenv bool хувиргалтын дараа
        // утга нь bool болсон байдаг.
        $wafBodyEncoding = $_ENV['RAPTOR_WAF_BODY_ENCODING'] ?? true;
        $tmplte->set('waf_body_encoding', $wafBodyEncoding ? '1' : '0');

        // Localization filter: {{ 'keyword'|text }}
        $tmplte->addFilter('text', function (string $key, $default = null): string {
            return $this->text($key, $default);
        });

        // Route generator filter: {{ 'route'|link }}, {{ 'route'|link({'key': value}) }}
        $tmplte->addFilter('link', function (string $routeName, array $params = [], bool $is_absolute = false): string {
            return $this->generateRouteLink($routeName, $params, $is_absolute);
        });

        // Route pattern filter: {{ 'route'|pattern }} -> /dashboard/pages/view/{id}
        //
        // link()-ээс ялгаатай нь param-уудыг орлуулахгүй, route-ийн placeholder
        // (жишээ {id})-ийг хэвээр буцаана. Client талд JS-ээр мөр render хийхэд
        // тохиромжтой - param утга (record.id) нь JS runtime дээр л мэдэгддэг
        // тул template дотор урьдчилан орлуулах боломжгүй:
        //   const view = `{{ 'page-view'|pattern }}`;       // /dashboard/pages/view/{id}
        //   a.href = view.replace('{id}', record.id);
        //
        // Application::pattern() нь mount prefix-ийг авто нэмнэ, getScriptPath()
        // нь subdirectory deploy-д зориулсан script prefix - link()-тэй ижил эрэмбэ.
        $tmplte->addFilter('pattern', function (string $routeName): string {
            try {
                return $this->getScriptPath()
                    . $this->getAttribute('application')->pattern($routeName);
            } catch (\Throwable $e) {
                if (CODESAUR_DEVELOPMENT) {
                    \error_log($e->getMessage());
                }
                return '#';
            }
        });

        return $tmplte;
    }

    /**
     * Output buffer (Клиент) - рүү JSON бүтэцтэй HTTP хариулт хэвлэх зориулалттай utility функц.
     * ----------------------------------------------------------------------------
     * Энэ функц нь API болон AJAX хариултыг стандартаар нэг хэлбэрээр өгөх/хэвлэх зорилготой.
     *
     *  HTTP Response Code-г динамикаар тохируулна
     *  Content-Type: application/json header-ыг зөв тохируулна
     *  headers_sent() -> Apache/Nginx/CLI дээр header аль хэдийн илгээгдсэн эсэхийг шалгана
     *  json_encode алдаа өгсөн тохиолдолд хоосон JSON `{}` дамжуулна (алдаанаас сэргийлнэ)
     *
     * Хэн ашиглах вэ?
     *  - Controller-уудаас AJAX/FETCH хариу өгөх үед (Users, RBAC, Menu...)
     *  - Modal / API endpoint-ууд
     *  - Форм submit -> JSON хариу
     *
     * `$code` параметр нь int|string гэж заасан шалтгаан:
     * ----------------------------------------------------
     *  Controller доторх Exception-уудын `$e->getCode()` нь заримдаа:
     *    * int (жишээ нь: 400, 401, 500)
     *    * string (жишээ: 'invalid-email', 'duplication', 'DB-ERR')
     * байдлаар ирдэг.
     *
     * PHP алдааны код string байх боломжтой учраас method signature-г
     *   -> `int|string $code`
     * гэж тодорхойлох нь зөв.
     *
     * Status code оноох дүрэм:
     * ----------------------------------------------------
     *   * $code нь зөв HTTP код (RFC 9110-ийн 100-599 мужид багтах,
     *     жишээ 400/401/403/404/500) бол -> тэрхүү HTTP response code-ыг
     *     бодитоор буцаана (http_response_code).
     *   * $code = 0 (default) бол -> 200 OK (амжилттай хариу).
     *   * $code нь тоон бус string (жишээ 'invalid-email') эсвэл 100-599
     *     мужаас гадуур код бол -> HTTP status code-д ямар ч нөлөө үзүүлэхгүй
     *     (IGNORE), 200 хэвээр үлдэнэ. Энэ тохиолдолд алдааг JSON body доторх
     *     `status: 'error'` envelope-оор клиентэд дамжуулна (frontend нь
     *     HTTP кодыг биш, тэрхүү envelope-ийг уншдаг).
     *
     * Тиймээс PDOException-ийн SQLSTATE string код (жишээ '23000') шиг
     * HTTP бус кодыг шууд дамжуулсан ч аюулгүй - method өөрөө түүнийг үл
     * тооцож, JSON envelope-оор алдааг мэдэгдэнэ. Хэрэв тодорхой HTTP
     * статус код заавал хэрэгтэй бол caller талдаа зөв int болгож хувиргана
     * (жишээ нь WebLogStatsController дахь `($code >= 400 && $code < 600) ? $code : 500`).
     *
     * @param array      $response  Клиентэд буцаагдах JSON structure
     * @param int|string $code      HTTP status code. Зөв HTTP integer бол
     *                              response code болж буцна; string эсвэл
     *                              танигдахгүй код бол үл тооцно (200 хэвээр).
     * @return void
     */
    public function respondJSON(array $response, int|string $code = 0): void
    {
        // Хэрвээ headers хараахан илгээгдээгүй бол л HTTP header бичнэ
        if (!\headers_sent()) {
            // HTTP статус кодыг оноох (зөвхөн 100-599 мужид багтах стандарт
            // код; 0/default, тоон бус string, эсвэл мужаас гадуур бол үл тооцно).
            //  - respondJSON([..], 403) -> HTTP 403 Forbidden
            //  - respondJSON([..], 200) -> HTTP 200 OK (default)
            $this->headerResponseCode($code);

            \header('Content-Type: application/json');
        }

        // Буруу UTF-8 байт нэг утганд байхад бүх хариу хоосрохоос сэргийлж U+FFFD-ээр
        // орлуулна. Бусад шалтгаанаар (NAN, recursion г.м.) хувиргаж чадахгүй бол
        // алдааг логдоод '{}' хэвлэнэ.
        $json = \json_encode($response, \JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            \error_log(\get_debug_type($this) . '::respondJSON: json_encode failed - ' . \json_last_error_msg());
            $json = '{}';
        }
        echo $json;
    }
    
    /**
     * Route нэрээр redirect хийх.
     *
     * @param string $routeName
     * @param array $params
     * @return void
     */
    public function redirectTo(string $routeName, array $params = [])
    {
        $link = $this->generateRouteLink($routeName, $params);
        \header('Location: ' . \filter_var($link, \FILTER_SANITIZE_URL), true, 302);
        exit;
    }

    /**
     * Raptor logging - системийн үйлдлийг log хүснэгтэд бичих.
     *
     * Энэ логийн механизм нь PSR-3 стандартын LogLevel болон
     * AbstractLogger загварт нийцсэн бөгөөд $level параметр нь заавал
     * \Psr\Log\LogLevel доторх стандарт log түвшнүүдийн аль нэг байх ёстой:
     *
     *   - LogLevel::EMERGENCY
     *   - LogLevel::ALERT
     *   - LogLevel::CRITICAL
     *   - LogLevel::ERROR
     *   - LogLevel::WARNING
     *   - LogLevel::NOTICE
     *   - LogLevel::INFO
     *   - LogLevel::DEBUG
     *
     * Log context дотор дараах мэдээллүүд автоматаар түүдэг:
     *   - server_request (code, method, target, remote_addr, user_agent)
     *   - authenticated user info (id, name, email, organization_id)
     *
     * Request body болон upload файлыг автоматаар хуулахгүй - лог хэт томордог
     * байсан. Дуудагч зөвхөн хэрэгтэйгээ өөрөө дамжуулна:
     *   - insert -> 'payload' (бичсэн өгөгдөл)
     *   - update -> 'changes' (recordChanges(): зөвхөн өөрчлөгдсөн талбар, old -> new)
     *   - view / засах форм нээх -> зөвхөн 'record_id' (хэн, аль байгууллагаас
     *     харсныг auth_user хадгална - бичлэгийн өгөгдлийг хуулахгүй)
     *   - delete -> 'record_id' + шалтгаан зэрэг жижиг талбар (бүтэн бичлэг trash-д)
     * Context-д 'server_request' өгвөл автомат metadata-г орлоно (requestMeta()-тай
     * нийлүүлж болно).
     *
     * Critical (English): the request body is NOT copied into the log any more -
     * pass only what matters ('payload' on insert, 'changes' on update, just
     * 'record_id' on view). LoginController's brute-force throttle reads
     * server_request.body.username, so the login log passes it explicitly -
     * keep that if you touch login logging.
     *
     * Хэрвээ Logger::log() дуудах үед хүснэгтийн нэр ($table) эсвэл
     * мессеж ($message) хоосон бол лог бичилтийг алгасан Exception шиднэ.
     *
     * @param string $table   Лог бичих хүснэгтийн нэр
     * @param string $level   PSR-3 стандартын log level
     * @param string $message Лог мессеж
     * @param array  $context Нэмэлт контекст мэдээлэл
     *
     * @see \Dashboard\Log\Logger
     */
    protected final function log(string $table, string $level, string $message, array $context = [])
    {
        try {
            if (empty($table) || empty($message)) {
                throw new \InvalidArgumentException("Log table info can't be empty!");
            }

            // Server request metadata (body/files хуулахгүй - дээрх тайлбарыг үз)
            if (!isset($context['server_request'])) {
                $context['server_request'] = $this->requestMeta();
            }

            // Authenticated user metadata
            $user = $this->getUser();
            $auth_user = $user?->profile ?? [];
            if (isset($auth_user['id']) && !isset($context['auth_user'])) {
                $context['auth_user'] = [
                    'id'         => $auth_user['id'],
                    'username'   => $auth_user['username'],
                    'first_name' => $auth_user['first_name'],
                    'last_name'  => $auth_user['last_name'],
                    'phone'      => $auth_user['phone'],
                    'email'      => $auth_user['email'],
                    // Үйлдлийг хийсэн байгууллагын ID - multi-tenant audit-д ашиглана
                    'organization_id' => $user?->organization['id'] ?? null,
                ];
                // Act As горимд хийгдсэн үйлдэл - аль ролиор харж байсныг тэмдэглэнэ
                $act_as = $this->getAttribute('act_as');
                if (!empty($act_as['role'])) {
                    $context['auth_user']['act_as'] = $act_as['role'];
                }
            }

            // Log бичих
            $logger = new Logger($this->pdo);
            $logger->setTable($table);
            $logger->log($level, $message, $context);
        } catch (\Throwable $e) {
            if (CODESAUR_DEVELOPMENT) {
                \error_log($e->getMessage());
            }
        }
    }

    /**
     * Лог-д бичих request metadata: хэл, method, target, IP, user agent.
     * Body, upload файл орохгүй.
     *
     * @return array
     */
    protected final function requestMeta(): array
    {
        $meta = [
            'code'   => $this->getLanguageCode(),
            'method' => $this->getRequest()->getMethod(),
            'target' => $this->getRequest()->getRequestTarget(),
        ];
        $serverParams = $this->getRequest()->getServerParams();
        if (isset($serverParams['REMOTE_ADDR'])) {
            $meta['remote_addr'] = $serverParams['REMOTE_ADDR'];
        }
        if (isset($serverParams['HTTP_USER_AGENT'])) {
            $meta['user_agent'] = $serverParams['HTTP_USER_AGENT'];
        }
        return $meta;
    }

    /**
     * Update лог-д: өөрчлөгдсөн талбаруудыг л ['field' => ['old' => .., 'new' => ..]]
     * хэлбэрээр буцаана. $before - өөрчлөхийн өмнөх бичлэг, $after - хадгалсны
     * дараах бичлэг (эсвэл бичсэн payload). Nested массив (LocalizedModel-ийн
     * 'localized' => [code => [field => ..]]) рекурсив харьцуулна.
     *
     * updated_at / updated_by нь өөрчлөлт биш тул тооцохгүй. '1' ба 1, null ба ''
     * ижил (DB-ээс string/null ирдэг, form '' илгээдэг) гэж үзэхийн тулд сул (!=)
     * харьцуулалт.
     *
     * @param array $before
     * @param array $after
     * @param array $ignore Харьцуулахгүй талбарууд
     * @return array Өөрчлөлт байхгүй бол хоосон массив
     */
    protected final function recordChanges(
        array $before,
        array $after,
        array $ignore = ['updated_at', 'updated_by']
    ): array {
        $changes = [];
        foreach ($after as $key => $value) {
            if (\in_array($key, $ignore, true)) {
                continue;
            }
            $old = $before[$key] ?? null;
            if (\is_array($value) && (\is_array($old) || $old === null)) {
                $nested = $this->recordChanges($old ?? [], $value, $ignore);
                if (!empty($nested)) {
                    $changes[$key] = $nested;
                }
            } elseif ($old != $value) {
                $changes[$key] = ['old' => $old, 'new' => $value];
            }
        }
        return $changes;
    }

    /**
     * Container instance авах.
     *
     * @return ContainerInterface|null
     */
    protected function getContainer(): ?ContainerInterface
    {
        return $this->getAttribute('container');
    }

    /**
     * Service-г container-аас авах.
     *
     * @param string $id Service ID
     * @return mixed
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Psr\Container\NotFoundExceptionInterface
     * @throws \RuntimeException Container байхгүй үед
     */
    protected function getService(string $id)
    {
        $container = $this->getContainer();
        if (!$container) {
            throw new \RuntimeException(
                'Container is not available. ' .
                'Make sure ContainerMiddleware is registered in Application.'
            );
        }
        return $container->get($id);
    }

    /**
     * Service байгаа эсэхийг шалгах.
     *
     * @param string $id Service ID
     * @return bool
     */
    protected function hasService(string $id): bool
    {
        $container = $this->getContainer();
        if (!$container) {
            return false;
        }
        return $container->has($id);
    }

    /**
     * PSR-14 Event dispatch helper.
     *
     * Container-д бүртгэгдсэн EventDispatcher ашиглан event илгээнэ.
     * EventDispatcher байхгүй бол чимээгүй алгасна.
     *
     * @param object $event Event объект
     */
    protected function dispatch(object $event): void
    {
        try {
            $this->getService('events')?->dispatch($event);
        } catch (\Throwable $e) {
            if (CODESAUR_DEVELOPMENT) {
                \error_log('EventDispatcher: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            }
        }
    }

    /**
     * Cache invalidation helper.
     * Заасан key-үүдийг cache-ээс устгана. Хэл бүрд давтагддаг key-д
     * {code} placeholder ашиглавал бүх хэлний cache-г устгана.
     *
     * @param string ...$keys Cache key-үүд (жишээ: 'languages', 'texts.{code}', 'settings.{code}')
     */
    protected function invalidateCache(string ...$keys): void
    {
        try {
            if (!$this->hasService('cache')) {
                return;
            }
            $cache = $this->getService('cache');
            if ($cache === null) {
                return;
            }
            $languages = $this->getAttribute('localization')['language'] ?? [];
            foreach ($keys as $key) {
                if (\str_contains($key, '{code}')) {
                    foreach (\array_keys($languages) as $code) {
                        $cache->delete(\str_replace('{code}', $code, $key));
                    }
                } else {
                    $cache->delete($key);
                }
            }
        } catch (\Throwable $e) {
            if (CODESAUR_DEVELOPMENT) {
                \error_log('Cache invalidation failed: ' . $e->getMessage());
            }
        }
    }
}
