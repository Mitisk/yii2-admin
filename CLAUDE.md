# Yii2 Admin (mitisk/yii2-admin) — инструкция для AI-ассистента

Этот файл описывает, как интегрировать админ-панель `mitisk/yii2-admin` в Yii2-проект
и как добавлять в неё сущности (компоненты), настройки, письма, пункты меню, виджеты
дашборда и собственные контроллеры. Он написан для Claude Code и других AI-ассистентов,
но пригоден и для разработчиков.

**Как подключить в проекте:** добавьте в `CLAUDE.md` вашего проекта строку
`@vendor/mitisk/yii2-admin/CLAUDE.md` (Claude Code импортирует файл), либо скопируйте
этот файл в `docs/` проекта. Версия модуля: см. `Mitisk\Yii2Admin\Module::VERSION`.

Все примеры ниже предполагают приложение `yii2-app-basic` с namespace `app\`.
Для advanced-шаблона замените `app\models` на `common\models`, `@app/views` на
`backend/views` и т.д.

---

## 1. Как устроена админка (прочитать обязательно)

- Модуль монтируется как `admin`, все URL начинаются с `/admin/`. Внутри модуля
  компонент `Yii::$app->user` подменяется на `adminUser` (identity —
  `Mitisk\Yii2Admin\models\AdminUser`, таблица `user`). Фронтовый `user` проекта
  не затрагивается, но таблица `user` общая. Сессия у них тоже общая, поэтому у `adminUser`
  все ключи сессии свои (`__admin_id`, `__admin_authKey`, `__admin_expire`,
  `__admin_absoluteExpire`, `__admin_returnUrl`) и своя cookie `_admin_identity`: вход на сайте
  и в админке в одном браузере не выбивает друг друга (страж — `tests/unit/auth/SessionKeysTest.php`).
  Новый параметр `yii\web\User`, который хранится в сессии, — тоже со своим именем.
- **Сущность в админке = запись в таблице `admin_model`** (AR-класс
  `Mitisk\Yii2Admin\models\AdminModel`, в UI называется «Компонент»). Запись хранит:
  название, alias (slug в URL), FQCN модели проекта, JSON-конфиг колонок списка (`list`),
  JSON-конфиг формы (`data`), ссылки-кнопки (`links`), подписи полей (`attribute_labels`).
- CRUD для всех сущностей обслуживает **один универсальный контроллер**
  `Mitisk\Yii2Admin\core\controllers\AdminController`. Правило
  `Mitisk\Yii2Admin\components\UrlRule` превращает `/admin/<alias>/<action>/` в
  `admin/core/<action>?model_class=<FQCN>`. Писать контроллеры/вьюхи для обычной
  сущности **не нужно** — нужна только AR-модель и запись в `admin_model`.
  `model_class` принимается только у активного компонента (`view = 1`), иначе 404.
- Форма и таблица собираются из классов полей `Mitisk\Yii2Admin\fields\*Field`
  по типу, указанному в JSON `data`.
- Файлы хранятся полиморфно в таблице `file` (`class_name`, `item_id`, `field_name`),
  физически — локально, на FTP или в S3 (настройка в админке).
- Права: Yii RBAC (`yii\rbac\DbManager`). На каждую сущность — четыре разрешения
  `{FQCN}\view`, `{FQCN}\create`, `{FQCN}\update`, `{FQCN}\delete`
  (например `app\models\Product\view`). Роль `admin` (и `superAdminRole`) проходит
  везде без этих разрешений.
- Настройки: таблица `settings` (key-value по разделам) + фасад `Yii::$app->settings`.
- Письма: таблица `email_templates` + сервис `Mitisk\Yii2Admin\components\MailService`.
- Меню слева: таблица `menu`, запись с `alias = 'admin'`, JSON-массив пунктов.
- Все действия create/update/delete пишутся в аудит-лог автоматически; журнал и лог ошибок сайта —
  `/admin/log/` (§9g).
- Доступ к редактору компонентов (`/admin/components/`) — только роль `superAdminRole`.
  Пользователь по умолчанию: `admin` / `123456` (создаётся миграцией модуля).

Полезно: любой компонент можно сначала настроить руками в UI (`/admin/components/update?id=N`), а потом
перенести миграцией. В редакторе для этого две вкладки (обе работают по сохранённому состоянию):

- **«Проверка»** (`components/ComponentDoctor`) — сверяет настройки с моделью и показывает, из-за чего раздел
  молча не работает: поле холста не в `rules()` (не сохранится), обязательного атрибута нет в форме, поля или
  колонки нет в модели, у select нет источника (метод, связь, enum), пустая форма или таблица, кнопки без
  ссылки в пуле, нет разрешений раздела. Число ошибок и замечаний — на ярлыке вкладки. Новая частая ошибка
  настройки — новая проверка в `ComponentDoctor::check()` и тест в `tests/unit/components/ComponentDoctorTest.php`.
- **«Миграция»** (`components/ComponentExporter`) — готовый файл миграции с `AdminRegistry::registerComponent()`
  и текущими настройками компонента (список, форма, ссылки, подписи), кнопка «Скопировать». Код проверен
  тестом: сгенерированная миграция воссоздаёт компонент один в один.

---

## 2. Подключение в проект

```bash
composer require mitisk/yii2-admin
composer require aws/aws-sdk-php      # только если нужен S3
```

### 2.1 Web-конфиг (`config/web.php`)

```php
'bootstrap' => ['log', 'admin'],          // ОБЯЗАТЕЛЬНО: модуль регистрирует URL-правила в bootstrap()
'modules' => [
    'admin' => ['class' => \Mitisk\Yii2Admin\Module::class],
],
'components' => [
    // ОБЯЗАТЕЛЬНО: модуль читает версию, логотип, SMTP и т.п. через этот компонент
    'settings' => ['class' => \Mitisk\Yii2Admin\components\SettingsComponent::class],
    // ОБЯЗАТЕЛЬНО: authManager использует кэш с id 'cache'
    'cache' => ['class' => \yii\caching\FileCache::class],
    // Модуль создаст authManager сам, если его нет, но лучше задать явно (нужен и в console)
    'authManager' => [
        'class' => \yii\rbac\DbManager::class,
        'defaultRoles' => ['guest', 'user'],
        'cache' => 'cache',
        'cacheKey' => 'rbac',
    ],
    // ОБЯЗАТЕЛЬНО: pretty URL
    'urlManager' => [
        'enablePrettyUrl' => true,
        'showScriptName' => false,
        'suffix' => '/',
        'normalizer' => [
            'class' => \yii\web\UrlNormalizer::class,
            'normalizeTrailingSlash' => true,
            'collapseSlashes' => true,
        ],
        'rules' => ['/' => 'site/index'],
    ],
    // Опционально: SEO-правила из админки
    'seo' => ['class' => \Mitisk\Yii2Admin\components\SeoManager::class],
],
```

`mailer` приложения не нужен: `MailService` строит свой SMTP-транспорт из настроек в БД.

### 2.2 Console-конфиг (`config/console.php`)

```php
'bootstrap' => ['log', 'admin'],   // даёт консольные команды модуля: php yii admin/update
'modules' => [
    'admin' => ['class' => \Mitisk\Yii2Admin\Module::class],
],
'components' => [
    // те же settings, cache, authManager, db, что и в web — вынесите в общий файл
],
```

Миграции проекта, которые регистрируют компоненты через AR `AdminModel`, вызывают
`Yii::$app->authManager` (создание разрешений) и могут обращаться к `Yii::$app->settings`.
Поэтому в консольном конфиге должны быть **те же** `settings`, `cache`, `authManager`
(вынесите их в общий файл и подключайте в оба конфига). Если `authManager` в консоли
отсутствует, разрешения для сущности **молча не создадутся** и пункт меню будет
скрыт для всех ролей, кроме супер-админа. Модуль в консоли регистрирует команды обновления
и добавляет путь миграций подключённого контента к обычной команде `migrate`.

### 2.3 Проверка

После настройки веб- и консольного приложения выполните `php yii admin/update/finish`.

1. `/admin/login` → `admin` / `123456`.
2. При смене версии пакета админка сама редиректит на `/admin/default/upgrade`,
   где можно применить миграции модуля из UI.
3. `/admin/components/` — список компонентов (нужна роль `superAdminRole`).

### 2.4 Обновление модуля

Обновление идёт через composer; файлы в `vendor/` руками не менять.

- **Из админки:** бейдж новой версии в футере → `/admin/default/update` (роль
  `superAdminRole`). Страница показывает проверки окружения (composer, PHP CLI,
  права на `vendor/`, `proc_open`), кнопку «Обновить сейчас» и живой лог. Кнопка
  запускает `php yii admin/update` фоновым процессом через `nohup` или PowerShell на Windows.
  Composer работает в консольном процессе.
- **Из консоли / cron:** `php yii admin/update` (нужен модуль в консольном конфиге,
  §2.2). `php yii admin/update/check` — только диагностика окружения.
- «Проверить обновление» (`php yii admin/update --mode=preview`) выводит план
  `composer update --dry-run` с версиями пакетов. Если Composer прошёл, а постобработка
  завершилась ошибкой, «Повторить миграции и завершение» (`--mode=retry-finish`) запускает
  только `admin/update/finish`.
- Карточки дополнений устанавливают `mitisk/yii2-admin-content` и `mitisk/yii2-lightweight-waf`.
  Консольные режимы `install-content` и `install-waf` требуют записи в `composer.json`, учитывают
  уже заданное ограничение пакета и затем запускают `admin/update/finish`. Включение WAF на сайте
  настраивается в `web/index.php` (§9d).
- На `/admin/components/` можно также установить `aws/aws-sdk-php` (`--mode=install-s3`)
  и `openspout/openspout` (`--mode=install-xlsx`), а также обновить зависимости проекта
  (`--mode=update-all` или `--mode=update-package:vendor/package`).
  Здесь используются тот же статус операции и журнал.
- На экране видны версии установленных пакетов, ошибки окружения и журнал текущей операции.
  Ручные команды можно скопировать из блока «Команды для сервера».
- Команда делает: `composer update mitisk/yii2-admin --with-dependencies
  --optimize-autoloader` (+ `--no-dev`, если vendor установлен без dev), затем в
  **новом процессе** `admin/update/finish`: миграции модуля, очистка кэша,
  запись версии в `GENERAL.version`.
- Состояние хранится в настройке `HIDDEN.admin_update_state` (JSON), лог — в
  `@runtime/admin-update/*.log` веб-приложения. Незавершённое обновление старше
  30 минут или с мёртвым процессом помечается как `failed`.
- Composer обновляет админку и установленный `mitisk/yii2-lightweight-waf` одной командой
  в пределах ограничений из `composer.json` проекта. Список пакетов берётся из
  `vendor/composer/installed.json`.
- Роль `superAdminRole` может задать пути к PHP CLI и Composer в «Настройки → Основные»
  (`GENERAL.php_path`, `GENERAL.composer_path`). Для пустых полей действует автопоиск.
- На время замены файлов (несколько секунд) админка может отдавать 500 — это
  нормально, страница обновления продолжает опрос.
- Первый переход на версию с этой функцией (1.6.0) делается вручную:
  `composer update mitisk/yii2-admin`, затем страница `/admin/default/upgrade`.

---

## 3. Добавление сущности (компонента) — основной сценарий

### 3.1 Порядок действий

1. Миграция: создать таблицу. **Первичный ключ обязан называться `id`** (ссылки,
   файлы и связи завязаны на `$model->id`).
2. AR-модель в проекте (`app\models\Product`) — см. требования в 3.2.
3. Миграция (или консольная команда): зарегистрировать компонент — создать/обновить
   запись `admin_model` через AR `Mitisk\Yii2Admin\models\AdminModel` (см. 3.9).
   Сохранение через AR автоматически добавляет пункт меню и создаёт RBAC-разрешения
   (только при `in_menu = 1`). Прямой `$this->insert('{{%admin_model}}', ...)` этого
   не делает.
4. Применить миграции, открыть `/admin/<alias>/`.

### 3.2 Требования к AR-модели

- Наследует `yii\db\ActiveRecord`, таблица с PK `id`.
- **Каждый атрибут, который редактируется в форме, должен быть в `rules()`** —
  админка делает `$model->load(post)` + `save()`; атрибуты вне правил молча
  игнорируются. Валидация модели — единственная серверная валидация.
- `attributeLabels()` — подписи по умолчанию для колонок и полей (их можно
  переопределить в `admin_model.attribute_labels` и в `label` поля холста).
- Для select со статическим списком: **public static** метод без обязательных
  параметров, возвращающий `[значение => подпись]`, например `getStatusList()`.
- Для select по связи: метод связи с **объявленным типом возврата**
  `\yii\db\ActiveQuery` (без `?`), например `getCategory(): \yii\db\ActiveQuery`.
  Без типа возврата метод не появится в UI-редакторе, хотя из JSON работать будет.
- Для множественного выбора (many-to-many) и для файлов без колонки в таблице —
  **публичное свойство** модели + правило `safe`. Имя свойства **не должно совпадать
  с именем связи** (`public $tag_ids` + `getTags()`, а не `public $tags`): свойство
  перекроет магический доступ к связи, и таблица/просмотр покажут пустоту.
- `TimestampBehavior` для `created_at`/`updated_at` (int) — рекомендуется;
  поля дат храните как unix timestamp (int) — так работает фильтр по датам.

Пример модели:

```php
<?php
namespace app\models;

use yii\behaviors\TimestampBehavior;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int|null $category_id
 * @property int $status
 * @property float|null $price
 * @property string|null $description
 * @property int $published
 * @property int|null $published_at
 * @property int|null $author_id
 * @property int $created_at
 * @property int $updated_at
 */
class Product extends ActiveRecord
{
    public const STATUS_DRAFT = 0;
    public const STATUS_ACTIVE = 1;

    /** @var int[] виртуальный атрибут для multi-select по связи getTags() */
    public $tag_ids = [];

    /** @var mixed виртуальный атрибут для файлов (колонки в таблице нет) */
    public $images;

    public static function tableName(): string
    {
        return '{{%product}}';
    }

    public function behaviors(): array
    {
        return [TimestampBehavior::class];
    }

    public function rules(): array
    {
        return [
            [['name', 'slug'], 'required'],
            [['name', 'slug'], 'string', 'max' => 255],
            [['slug'], 'unique'],
            [['category_id', 'status', 'published', 'published_at', 'author_id'], 'integer'],
            [['price'], 'number'],
            [['description'], 'string'],
            [['tag_ids', 'images'], 'safe'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'name' => 'Название',
            'slug' => 'URL',
            'category_id' => 'Категория',
            'status' => 'Статус',
            'price' => 'Цена',
            'description' => 'Описание',
            'published' => 'Опубликован',
            'published_at' => 'Дата публикации',
            'author_id' => 'Автор',
        ];
    }

    /** Источник значений для select (тип источника "method"). */
    public static function getStatusList(): array
    {
        return [
            self::STATUS_DRAFT => 'Черновик',
            self::STATUS_ACTIVE => 'Активен',
        ];
    }

    /** hasOne — одиночный select по связи, значение пишется в category_id. */
    public function getCategory(): ActiveQuery
    {
        return $this->hasOne(Category::class, ['id' => 'category_id']);
    }

    /** many-to-many через viaTable — множественный select. */
    public function getTags(): ActiveQuery
    {
        return $this->hasMany(Tag::class, ['id' => 'tag_id'])
            ->viaTable('{{%product_tag}}', ['product_id' => 'id']);
    }
}
```

### 3.3 Поля записи `admin_model`

| Поле | Назначение |
|---|---|
| `name` | Название компонента (заголовок раздела, пункт меню). |
| `alias` | Slug в URL: `/admin/<alias>/`. Только `a-z0-9-`, кириллица транслитерируется автоматически. Уникален. Не должен совпадать с зарезервированными (см. §11). |
| `table_name` | Имя таблицы **без префикса**. Уникальный индекс. |
| `model_class` | FQCN AR-модели (`app\models\Product`). |
| `admin_label` | Атрибут-заголовок записи (хлебные крошки, подписи в связях, аудит). Если пусто — `name`, затем `title`. |
| `view` | 1 — компонент активен и виден. 0 — скрыт (так «удаляют» компонент). |
| `in_menu` | 1 — при сохранении через AR добавится пункт в меню и создадутся разрешения для роли `manager`. |
| `can_create` | 1 — показывать кнопку «Добавить». |
| `non_encode` | 1 — не экранировать HTML в ячейках/просмотре. |
| `default_sort_attribute`, `default_sort_direction` | Сортировка списка по умолчанию. Направление: `SORT_ASC` (4) / `SORT_DESC` (3). Пусто — по PK. |
| `attribute_labels` | JSON `{"attr": "Подпись"}` — переопределяет `attributeLabels()` модели. |
| `file_path` | Серверный путь для файлов именно этого компонента, напр. `/web/uploads/products/`. Если задан — файлы хранятся локально по этому пути, минуя глобальное хранилище. |
| `default_page_size` | Число записей на странице списка. Доступны 20, 50 и 100, по умолчанию 20. Настраивается на вкладке «Таблица (Grid)» и включается в экспорт миграции. |
| `search_fields` | Карта столбцов и режимов поиска в списке и XLSX. Режимы `contains`, `prefix`, `exact`. Пустой массив возвращает поиск подстроки по всем атрибутам. |
| `list` | JSON-конфиг колонок таблицы (§3.4). **Если пусто — таблица будет без колонок.** |
| `data` | JSON-конфиг формы/холста (§3.5). **Если пусто — форма пустая.** |
| `links` | JSON-пул ссылок-кнопок (§3.8). |

Важно: открытие `/admin/components/` автоматически создаёт записи `admin_model`
(`view = 1`, `name = table_name`, без alias и класса) для **всех** таблиц БД, которых
там ещё нет. Поэтому в миграции всегда ищите существующую запись по `table_name`
и обновляйте её, а не вставляйте новую (иначе — нарушение уникального индекса).

### 3.4 Формат `list` (колонки таблицы)

Размер из `per-page` в URL имеет приоритет для открытой выборки. Личная настройка
для компонента обновляется при выборе размера страницы в самом списке.

Объект, ключ — имя колонки, порядок ключей = порядок колонок. Показываются только
колонки с `"on": "1"`.

```json
{
  "admin_checkbox": {"on": "1"},
  "admin_number":   {"on": "1"},
  "name":           {"on": "1"},
  "category_id":    {"on": "1"},
  "price":          {"on": "1"},
  "published_at":   {"on": "1"},
  "published":      {"on": "1"},
  "author_id":      {"on": "1"},
  "admin_link_1":   {"on": "1", "type": "links", "name": "Ссылки", "items": ["lnk_site"]},
  "admin_actions":  {"on": "1", "data": {"view": "1", "update": "1", "delete": "1"}}
}
```

- `admin_checkbox` — чекбоксы для массового удаления; `admin_number` — порядковый №.
- `admin_actions` — кнопки действий. Если ключ отсутствует — доступны все действия.
  Если ключ есть, но `on` пустой — действия (и права view/update/delete на уровне
  компонента) отключены полностью. Флаги действуют и на сервере: выключенное действие
  (`view`, `update` — включая переключатели в списке, `delete` — включая массовое удаление)
  отвечает 403, а не только прячет кнопку. Защищать запись трейтами «только чтение» ради
  этого больше не нужно.
- `admin_link_*` — слот ссылок-кнопок из пула `links`.
- Рендер колонки (бейджи для select, превью файлов, тумблер для чекбокса, аватар
  для пользователя, формат даты, фильтры) берётся из описания одноимённого поля
  в `data`. Колонка, которой нет в `data`, выводится как обычный атрибут.
- Общий поиск ищет `LIKE` по всем атрибутам модели; фильтры по колонкам включаются
  кнопкой в шапке списка.

### 3.5 Формат `data` (визуальный холст формы)

Массив элементов в порядке вывода. Элемент либо поле модели, либо контент-блок.

Поле модели (все ключи, кроме `name`, `type`, необязательны):

```json
{
  "name": "category_id",
  "label": "Категория",
  "type": "select",
  "width": "50",
  "required": true,
  "readonly": false,
  "hint": "Подсказка под полем",
  "roles": ["admin", "manager"],
  "withTime": false,
  "fileMultiple": false,
  "selectMultiple": false,
  "selectSourceType": "entity",
  "selectSourceVal": "getCategory",
  "selectSaveMethod": ""
}
```

- `width`: `"100"`, `"50"`, `"33"`, `"25"` (доля строки формы).
- `roles`: массив имён ролей/разрешений; поле видно, если у пользователя есть хотя бы
  одно (`@` — любой авторизованный). Пусто — видно всем.
- `required` и `readonly` — в форме HTML-атрибуты; серверная валидация — `rules()` модели.
  Исключения: `readonly` у `posted` убирает переключатель в списке (сервер его тоже не примет),
  у `user` — поиск и кнопку «Убрать».
- `data` можно сохранять JSON-строкой или массивом; переносы строк и обратные слеши внутри
  значений (подсказки, пути) сохраняются как есть.
- Не добавляйте ключи, которых нет в этой схеме: неизвестный ключ передаётся
  в конструктор класса поля и вызовет исключение «Setting unknown property».

Контент-блоки (`isContent: true`):

```json
{"isContent": true, "type": "header",    "tag": "h3", "text": "Основное", "width": "100"}
{"isContent": true, "type": "paragraph", "text": "Пояснение для редактора", "width": "100"}
{"isContent": true, "type": "divider"}
{"isContent": true, "type": "link", "link_id": "lnk_site", "label": "Открыть на сайте", "width": "25"}
```

Типы полей (`type`):

| type | Что рендерит | Колонка в БД | Примечания |
|---|---|---|---|
| `text` | `<input type=text>` | string | В списке `strip_tags`. |
| `textarea` | textarea | text | |
| `html` | textarea + Ace (HTML-код) | text | Сохраняется как есть. Для вывода HTML в просмотре нужен `non_encode = 1`. |
| `visual` | WYSIWYG Trumbowyg | text | То же. |
| `select` | Tom Select | int/string или виртуальный атрибут | См. §3.6. |
| `file` | FileUploader (превью, alt, lightbox) | int/string или виртуальный атрибут | См. §3.7. |
| `date` | date / datetime-local (`withTime`) | int (timestamp) или datetime/string | Int-колонка получает unix timestamp; строковая — `Y-m-d` или `Y-m-dTH:i:s`. Фильтр в списке: `=`, `≥`, `≤`. |
| `posted` | чекбокс 1/0; в списке — тумблер с AJAX-переключением | tinyint | Для колонок `active`, `published`, `status` подписи «Активно/Неактивно». Тумблер (`update-attribute`) меняет только поле `posted` своего раздела: не `readonly`, видимое по `roles`, безопасное в `rules()`; значение проходит `validate()`, правка пишется в аудит. |
| `number` | `<input type=number>` | int/decimal | |
| `hidden` | скрытый input | любая | Без `value` в JSON отправляет пустое значение; для константы добавьте `"value": "..."`. |
| `user` | автокомплит по таблице `user`, в списке аватар + имя + роли | int (id пользователя) | Фильтр: число — id пользователя (ссылки вида `?Model[user_id]=5`), текст — поиск по логину/имени/email. |

Автоопределение типа по имени колонки в UI-редакторе: `created_at|updated_at|date|datetime` → date,
`text|data|json|html` → textarea, `file|image|files|images` → file, `published|active` → posted,
`user_id|author_id|created_by|updated_by|owner_id` → user, остальное → text.

### 3.6 Select: три сценария

1. **Статический список** — `selectSourceType: "method"`, `selectSourceVal: "getStatusList"`,
   `name` = колонка (`status`). Значение сохраняется обычным `load()`.
2. **Связь hasOne (внешний ключ)** — `selectSourceType: "entity"`, `selectSourceVal: "getCategory"`,
   `name` = колонка FK (`category_id`), `selectSaveMethod` пустой. Значение сохраняется
   обычным `load()`. Варианты — все записи связанной модели; подпись берётся из
   `admin_label` компонента связанной модели, иначе из `name|title|label|key|username|email|slug`.
   В списке — цветной бейдж со ссылкой на карточку связанной записи (если у неё есть компонент).
3. **Many-to-many** — `selectMultiple: true`, `selectSourceType: "entity"`,
   `selectSourceVal: "getTags"`, `selectSaveMethod: "getTags"` (можно опустить —
   подставится источник), `name` = **виртуальное свойство** (`tag_ids`), не совпадающее
   с именем связи. Связь — `hasMany(...)->viaTable(...)`. При сохранении админка делает
   `unlinkAll` + `link` по junction-таблице; при удалении записи — `unlinkAll`.
   Junction-таблица должна существовать (`product_tag(product_id, tag_id)`).
4. **PHP enum** — `selectSourceType: "enum"`, `selectSourceVal: "app\\enums\\OrderStatus"` (FQCN
   backed enum), `name` = колонка. Значение — `value` варианта, подпись — его `label()`, если метод
   есть, иначе имя варианта. Статический метод-обёртка в модели не нужен. В редакторе раздела —
   «Источник данных → Перечисление (PHP enum)» и полное имя класса. Не backed enum или класса нет —
   пустой список и warning в лог.

### 3.7 Файлы

- `name` поля — либо колонка таблицы, либо виртуальное свойство. Если колонка есть,
  после загрузки в неё записывается **id записи `file`** (последнего файла) — делайте
  колонку `int` или `string`, не `required`.
- Файлы хранятся в таблице `file`: `class_name = FQCN модели`, `item_id = id записи`,
  `field_name = имя поля`. Получить на фронте:

```php
use Mitisk\Yii2Admin\fields\FieldsHelper;

/** @var \Mitisk\Yii2Admin\models\File[] $files */
$files = FieldsHelper::getFiles($product, 'images');
foreach ($files as $file) {
    $url = $file->getUrl();        // публичный URL (local / S3 / FTP)
    $alt = $file->alt_attribute;
    $isImage = $file->isImage();
}
```

- Хранилище по умолчанию выбирается в админке (`Настройки → Файлы`): `local`
  (папка `uploads/` относительно текущей директории, путь в БД вида
  `/web/uploads/<name>`), `s3`, `ftp`. Если у компонента задан `file_path`
  (например `/web/uploads/products/`), файлы кладутся в `@app/web/uploads/products/`
  и отдаются как `/web/uploads/products/<name>`.
- **Проверьте, что путь `/web/...` доступен по HTTP** (document root — корень проекта
  или есть соответствующий rewrite/alias): URL строятся именно так.
- Старый формат «путь к файлу прямо в колонке» (`image = 'pic.jpg'`) тоже
  поддерживается на чтение: URL = `file_path` + значение.

### 3.8 Ссылки-кнопки (`links`)

Переиспользуемые кнопки с подстановкой атрибутов записи в URL: `{id}`, `{slug}`, любой атрибут.

```json
[
  {"id": "lnk_site", "title": "На сайте", "icon": "icon-external-link",
   "color": "pastel-blue", "url": "/product/{slug}/", "target": "_blank"},
  {"id": "lnk_recalc", "title": "Пересчитать", "icon": "icon-refresh-ccw",
   "color": "pastel-green", "url": "/admin/reports/recalc/?id={id}", "target": "ajax"}
]
```

- `target`: `_self`, `_blank`, `ajax` (POST с CSRF на `url` через fetch; кнопка подсвечивается
  зелёным/красным по HTTP-статусу ответа, тело ответа не показывается).
- `icon` — только из белого списка `Mitisk\Yii2Admin\core\components\LinkPalette::icons()`
  (`icon-eye`, `icon-edit-3`, `icon-trash-2`, `icon-plus`, `icon-search`, `icon-settings`,
  `icon-info`, `icon-copy`, `icon-link`, `icon-external-link`, `icon-download`,
  `icon-upload`, `icon-mail`, `icon-file`, `icon-folder`, `icon-calendar`, `icon-clock`,
  `icon-check`, `icon-x`, `icon-star`, `icon-user`, `icon-users`, `icon-lock`,
  `icon-refresh-ccw`, `icon-printer`, `icon-arrow-right`, `icon-home`, `icon-filter`,
  `icon-play` и др.). Неизвестная иконка/цвет молча отбрасываются.
- `color`: `pastel-blue|green|pink|yellow|purple|orange|cyan|red|gray`.
- Использование: в `list` через слот `admin_link_*` (`items: ["lnk_site"]`), в `data`
  через контент-блок `type: "link"`.

### 3.9 Полный пример миграции регистрации компонента

```php
<?php

use yii\db\Migration;
use Mitisk\Yii2Admin\models\AdminModel;
use Mitisk\Yii2Admin\models\AdminModelInfo;
use Mitisk\Yii2Admin\models\Menu;

/**
 * Регистрирует сущность app\models\Product в админке.
 * Таблица product должна быть создана предыдущей миграцией.
 */
class m260101_000100_register_product_admin_component extends Migration
{
    private const TABLE = 'product';
    private const ALIAS = 'product';
    private const MODEL = \app\models\Product::class;

    public function safeUp(): void
    {
        // /admin/components/ мог уже создать «пустую» запись для таблицы — обновляем её.
        $component = AdminModel::findOne(['table_name' => self::TABLE]) ?? new AdminModel();

        $component->setAttributes([
            'name'        => 'Товары',
            'alias'       => self::ALIAS,
            'table_name'  => self::TABLE,
            'model_class' => self::MODEL,
            'admin_label' => 'name',
            'view'        => 1,
            'in_menu'     => 1,   // пункт меню + разрешения для роли manager (см. afterSave)
            'can_create'  => 1,
            'non_encode'  => 0,
            'file_path'   => '/web/uploads/products/',
            'default_sort_attribute' => 'id',
            'default_sort_direction' => SORT_DESC,
            'attribute_labels' => ['slug' => 'URL (slug)'],
            'links' => [
                ['id' => 'lnk_site', 'title' => 'На сайте', 'icon' => 'icon-external-link',
                 'color' => 'pastel-blue', 'url' => '/product/{slug}/', 'target' => '_blank'],
            ],
            'list' => [
                'admin_checkbox' => ['on' => '1'],
                'admin_number'   => ['on' => '1'],
                'name'           => ['on' => '1'],
                'category_id'    => ['on' => '1'],
                'status'         => ['on' => '1'],
                'price'          => ['on' => '1'],
                'published_at'   => ['on' => '1'],
                'published'      => ['on' => '1'],
                'author_id'      => ['on' => '1'],
                'admin_link_1'   => ['on' => '1', 'type' => 'links', 'name' => '', 'items' => ['lnk_site']],
                'admin_actions'  => ['on' => '1', 'data' => ['view' => '1', 'update' => '1', 'delete' => '1']],
            ],
            // data — строка JSON
            'data' => json_encode([
                ['isContent' => true, 'type' => 'header', 'tag' => 'h3', 'text' => 'Основное'],
                ['name' => 'name', 'label' => 'Название', 'type' => 'text', 'required' => true, 'width' => '50'],
                ['name' => 'slug', 'label' => 'URL', 'type' => 'text', 'required' => true, 'width' => '50',
                 'hint' => 'Латиница и дефисы'],
                ['name' => 'category_id', 'label' => 'Категория', 'type' => 'select', 'width' => '50',
                 'selectSourceType' => 'entity', 'selectSourceVal' => 'getCategory'],
                ['name' => 'status', 'label' => 'Статус', 'type' => 'select', 'width' => '50',
                 'selectSourceType' => 'method', 'selectSourceVal' => 'getStatusList'],
                ['name' => 'tag_ids', 'label' => 'Теги', 'type' => 'select', 'selectMultiple' => true,
                 'selectSourceType' => 'entity', 'selectSourceVal' => 'getTags', 'selectSaveMethod' => 'getTags'],
                ['name' => 'price', 'label' => 'Цена', 'type' => 'number', 'width' => '33'],
                ['name' => 'published_at', 'label' => 'Дата публикации', 'type' => 'date', 'withTime' => true, 'width' => '33'],
                ['name' => 'published', 'label' => 'Опубликован', 'type' => 'posted', 'width' => '33'],
                ['isContent' => true, 'type' => 'divider'],
                ['name' => 'description', 'label' => 'Описание', 'type' => 'visual'],
                ['name' => 'images', 'label' => 'Изображения', 'type' => 'file', 'fileMultiple' => true],
                ['name' => 'author_id', 'label' => 'Автор', 'type' => 'user', 'roles' => ['admin']],
                ['isContent' => true, 'type' => 'link', 'link_id' => 'lnk_site', 'label' => 'На сайте', 'width' => '25'],
            ], JSON_UNESCAPED_UNICODE),
        ], false);

        if (!$component->save()) {
            throw new \RuntimeException('AdminModel: ' . print_r($component->getErrors(), true));
        }

        // Инструкция для контент-менеджеров (кнопка «i» над списком) — опционально
        $info = AdminModelInfo::findOne(['model_class' => self::MODEL]) ?? new AdminModelInfo(['model_class' => self::MODEL]);
        $info->content = '<p>Slug должен быть уникальным. Картинки — не более 5 штук.</p>';
        $info->save();

        // Разрешения для дополнительных ролей (manager получил их автоматически)
        $this->grantModelPermissions(self::MODEL, 'moderator', ['view', 'update']);
    }

    public function safeDown(): void
    {
        Menu::removeFromMenu('admin', '/admin/' . self::ALIAS . '/');
        AdminModelInfo::deleteAll(['model_class' => self::MODEL]);
        AdminModel::deleteAll(['table_name' => self::TABLE]);

        $auth = Yii::$app->authManager;
        foreach (['view', 'create', 'update', 'delete'] as $action) {
            if ($p = $auth->getPermission(self::MODEL . '\\' . $action)) {
                $auth->remove($p);
            }
        }
    }

    private function grantModelPermissions(string $modelClass, string $roleName, array $actions): void
    {
        $auth = Yii::$app->authManager;
        $role = $auth->getRole($roleName);
        if (!$role) {
            return;
        }
        $titles = ['view' => 'Просмотр', 'create' => 'Создание', 'update' => 'Изменение', 'delete' => 'Удаление'];
        foreach ($actions as $action) {
            $name = $modelClass . '\\' . $action;
            $permission = $auth->getPermission($name);
            if (!$permission) {
                $permission = $auth->createPermission($name);
                $permission->description = $titles[$action] . ': ' . \yii\helpers\StringHelper::basename($modelClass);
                $auth->add($permission);
            }
            if (!$auth->hasChild($role, $permission)) {
                $auth->addChild($role, $permission);
            }
        }
    }
}
```

Если нужно обновить уже существующий компонент (добавили колонку) — та же миграция:
`findOne(['table_name' => ...])`, правка `list`/`data`, `save()`.

### 3.9a Короче: `AdminRegistry`

`Mitisk\Yii2Admin\components\AdminRegistry` делает то же, что пример выше, одной строкой и
идемпотентно (повторный запуск обновляет, а не дублирует); при ошибке бросает `\RuntimeException`
с ошибками AR. Работает в консоли с одними `db` и `authManager` (без settings, cache, user, session).

```php
use Mitisk\Yii2Admin\components\AdminRegistry;

public function safeUp(): void
{
    AdminRegistry::registerComponent([
        'table_name' => 'product', 'model_class' => Product::class, 'name' => 'Товары', 'alias' => 'products',
        'admin_label' => 'name', 'can_create' => true,
        'list' => [...], 'data' => [...], 'links' => [...],   // массивы, кодирует сам
    ]);                                                       // in_menu по умолчанию false — меню ниже
    AdminRegistry::upsertMenuGroup('Каталог', 'fas fa-box', [
        ['text' => 'Товары', 'href' => '/admin/products/', 'rule' => Product::class . '\view'],
    ]);
    AdminRegistry::grantModelPermissions(Product::class, 'manager', ['view', 'update']);
    AdminRegistry::registerController('reports', ReportsController::class, ['access' => 'viewReports']);
    AdminRegistry::registerDashboardWidget('OrdersTodayWidget', OrdersTodayWidget::class, 3);
}

public function safeDown(): void
{
    AdminRegistry::removeMenuItems(['/admin/products/']);   // пустая группа уходит сама
    AdminRegistry::unregisterComponent('product');
    AdminRegistry::unregisterController('reports');
    AdminRegistry::unregisterDashboardWidget('OrdersTodayWidget');
}
```

Ещё: `upsertMenuRoot($text, $href, $icon, $rule)`, `prependMenuChild($group, $child)`,
`renameMenuItem($href, $text)`. Право пункта меню по умолчанию — `admin`. Меню пишется без
`Menu::afterSave` (тот пересинхронизирует `admin_model.in_menu`).

### 3.10 Права и меню для сущности

- Проверки в универсальном контроллере: `index/view` → `{FQCN}\view`,
  `create` → `{FQCN}\create`, `update` + AJAX-тумблер → `{FQCN}\update`,
  `delete` + массовое удаление → `{FQCN}\delete`. Либо роль `admin`.
- `AdminModel::afterSave()` при `in_menu = 1` и непустом `alias`:
  добавляет пункт `['text' => name, 'href' => '/admin/<alias>/', 'icon' => 'far fa-circle',
  'rule' => '{FQCN}\view']` **в корень** меню (идемпотентно по `href`) и создаёт
  четыре разрешения, привязывая их к роли `manager`.
- Хотите пункт во вложенном подменю — держите `in_menu = 0` и добавьте пункт
  вручную (§4); иначе при следующем сохранении компонента появится дубликат в корне.
- Супер-админ видит пункт через цепочку `superAdminRole → admin → manager → {FQCN}\view`.
- Разрешения для других ролей — через `/admin/role/` или `authManager` (см. пример выше).

### 3.11 Чек-лист после добавления

1. `/admin/<alias>/` открывается, колонки на месте, поиск и фильтры работают.
2. «Добавить» → форма со всеми полями, запись сохраняется (ошибки `rules()` выводятся во flash).
3. Карточка `view` показывает поля; `delete` удаляет файлы и связи.
4. Пункт меню виден нужным ролям.
5. В UI-редакторе (`/admin/components/`) компонент открывается без ошибок.

---

## 4. Меню слева

Хранится в `menu.data` (запись `alias = 'admin'`) как JSON-массив:

```json
[
  {"text": "Главная", "href": "/admin/", "icon": "fas fa-home", "target": "_self", "rule": "accessAdmin", "title": ""},
  {"text": "Каталог", "href": "#", "icon": "fas fa-box", "target": "_self", "rule": "app\\models\\Product\\view", "title": "",
   "children": [
     {"text": "Товары",    "href": "/admin/product/",  "icon": "empty", "target": "_self", "rule": "app\\models\\Product\\view",  "title": ""},
     {"text": "Категории", "href": "/admin/category/", "icon": "empty", "target": "_self", "rule": "app\\models\\Category\\view", "title": ""}
   ]}
]
```

- `icon` — классы Font Awesome 5 (`fas fa-…`, `far fa-…`); `empty` — без иконки (для детей).
- `rule` — имя разрешения или роли; пункт скрывается, если `Yii::$app->user->can(rule)` ложно.
  Пустое — виден всем. Если у родителя нет видимых детей, он всё равно показывается —
  задавайте `rule` и родителю.
- Активный пункт вычисляется по префиксу URL автоматически.

Добавить/удалить пункт в корне (идемпотентно по `href`):

```php
use Mitisk\Yii2Admin\models\Menu;

Menu::addToMenu('admin', [
    'text' => 'Отчёты', 'href' => '/admin/reports/', 'icon' => 'fas fa-chart-bar',
    'target' => '_self', 'rule' => 'viewReports', 'title' => '',
]);
Menu::removeFromMenu('admin', '/admin/reports/');
```

Вложенный пункт — правкой JSON:

```php
$menu = Menu::findOne(['alias' => 'admin']);
$items = json_decode($menu->data, true) ?: [];
$items[] = [ /* родитель с children, как выше */ ];
$menu->data = json_encode(array_values($items), JSON_UNESCAPED_UNICODE);
$menu->save(false);
```

**Редактор меню** — `/admin/menu/` (роль `superAdminRole`; `controllers/MenuController`, экран —
`views/menu/index.php`, `assets/src/admin/menu-editor.js` и `menu-editor.css`, страж —
`tests/unit/menu/MenuEditorTest.php`). Дерево пунктов с перетаскиванием (два уровня — столько показывает
боковое меню), форма пункта: название, ссылка, иконка, «Кто видит» (роль или право; пусто — все вошедшие),
новая вкладка, подсказка. Все меню сохраняются одним запросом `POST /admin/menu/save/` (поле `menus` — JSON)
в одной транзакции; удаление меню — только POST. Пункты перед записью проходят `Menu::sanitizeItems()`:
остаются только поля из примера выше, ссылка — адрес сайта (`/...`), `http(s)://` или `#`, пункт без названия
отбрасывается, третий уровень не сохраняется. Кроме бокового меню (`alias = admin`, название и алиас не
меняются) можно завести свои меню проекта: в коде сайта их получают как `Menu::findOne(['alias' => 'footer'])`
и разбирают `data`.

Редактор меню в UI: `/admin/menu/`. Сохранение меню синхронизирует флаг
`admin_model.in_menu` по корневым `href` вида `/admin/<alias>/`.

Примечание: в README описано событие `MenuWidget::EVENT_BEFORE_RENDER` для
динамических пунктов. В текущей версии изменения `$event->menuArray` из обработчика
не попадают в рендер, а `Yii::$app->on(...)` не ловит событие виджета. Используйте
хранение пунктов в БД, как выше.

---

## 5. Настройки (константы сайта)

Таблица `settings`: `model_name` (ключ раздела), `attribute`, `value` (всегда строка),
`type`, `label`, `description`. Уникальный индекс `(model_name, attribute)`.
Таблица `settings_block`: `model_name`, `label`, `description` — заголовок/описание вкладки.

Разделы (вкладки на `/admin/settings/`):

| Ключ `model_name` | Где показывается |
|---|---|
| `GENERAL` | Вкладка «Основные» (`site_name`, `admin_email`, `timezone`, `api_key`, `composer_path`, `php_path`, служебный `version`). |
| `ADMIN` | Вкладка «Панель администратора» (`logo`, тип `file`; `bar_enabled`, `bar_mode`, `bar_position` — панель на сайте; `pages_enabled`, `pages_iframe_hosts` — страницы, §9c). |
| `HIDDEN` | Не показывается (`mail_layout`, `admin_update_state`). |
| `Mitisk\Yii2Admin\models\File` | Вкладка «Файлы» (storage_type, s3_*, ftp_*). |
| `Mitisk\Yii2Admin\models\MailTemplate` | SMTP: `mailserver_host`, `mailserver_port`, `mailserver_login`, `mailserver_password`, `mailserver_from_name`. |
| `Mitisk\Yii2Admin\models\AdminUser` | Выбор шаблонов писем пользователей (`mail_template_new_password` и др.). |
| FQCN модели проекта (`app\models\Product`) | Отдельная вкладка с названием компонента **и** кнопка-шестерёнка над списком этого компонента (для роли `admin`). |
| Любой свой ключ (`SHOP`) | Отдельная вкладка; заголовок берётся из `settings_block`. |

Зарезервированы: `GENERAL`, `ADMIN`, `HIDDEN`, `Mitisk\Yii2Admin\models\File`.

Типы (`type`) и приведение при чтении: `string` (по умолчанию), `text`/`textarea`
(textarea), `integer` → int, `float` → float, `boolean` → bool (`'1'|'true'|'on'`),
`json` → array (`json_decode`), `mail_template` → выпадающий список slug'ов шаблонов
писем, `file` → URL файла (используйте только для `ADMIN.logo`; в своих разделах
рендерится как текст).

Чтение/запись в коде:

```php
$currency = Yii::$app->settings->get('SHOP', 'currency', 'RUB');       // с дефолтом
$enabled  = Yii::$app->settings->get('SHOP', 'orders_enabled', false);  // bool
$limits   = Yii::$app->settings->get('SHOP', 'limits', []);             // json → array

Yii::$app->settings->set('SHOP', 'currency', 'USD');                     // type по умолчанию 'string'
Yii::$app->settings->set('SHOP', 'limits', json_encode($arr), 'json');  // значение приводится к строке
```

`set()` создаёт запись, если её нет, но **не** задаёт `label`/`description`. Для
настроек, которые админ будет видеть и редактировать, создавайте их миграцией:

```php
use Mitisk\Yii2Admin\models\Settings;
use Mitisk\Yii2Admin\models\SettingsBlock;

$block = SettingsBlock::findOne(['model_name' => 'SHOP']) ?? new SettingsBlock(['model_name' => 'SHOP']);
$block->label = 'Магазин';
$block->description = 'Параметры оформления заказа';
$block->save();

$rows = [
    // attribute, value, type, label, description
    ['currency',            'RUB',       'string',        'Валюта',                  'Код ISO 4217'],
    ['min_order',           '1000',      'integer',       'Минимальная сумма заказа', null],
    ['orders_enabled',      '1',         'boolean',       'Приём заказов',           null],
    ['order_notify_emails', '',          'text',          'Email для уведомлений',   'Через запятую'],
    ['mail_template_order', 'new_order', 'mail_template', 'Шаблон письма о заказе',  null],
];
foreach ($rows as [$attribute, $value, $type, $label, $description]) {
    $s = Settings::findOne(['model_name' => 'SHOP', 'attribute' => $attribute])
        ?? new Settings(['model_name' => 'SHOP', 'attribute' => $attribute]);
    $s->value = $value;
    $s->type = $type;
    $s->label = $label;
    $s->description = $description;
    $s->updated_at = time();
    $s->save();
}
```

Нюансы:
- Кэш настроек — in-memory на время запроса; `set()` его сбрасывает. Внешнего кэша нет.
- `attribute` — `^[A-Za-z_][A-Za-z0-9_]*$`.
- Настройки по FQCN модели удобно использовать для параметров конкретной сущности
  (`Yii::$app->settings->get(Product::class, 'per_page', 20)`).
- Интерфейс `Mitisk\Yii2Admin\components\PermissionConst` — легаси, в модуле не используется.

---

## 6. Письма

Таблица `email_templates`: `slug` (`^[a-z0-9_-]+$`, уникален), `name`, `subject`, `body`
(HTML с плейсхолдерами `{{VAR}}`), `params` (JSON с описанием переменных), `active`.
UI: `/admin/email-template/` (роли `superAdminRole`, `admin`), там же тестовая
отправка и общий макет письма.

Регистрация шаблона миграцией:

```php
use Mitisk\Yii2Admin\models\EmailTemplate;

$tpl = EmailTemplate::findOne(['slug' => 'new_order']) ?? new EmailTemplate(['slug' => 'new_order']);
$tpl->name    = 'Новый заказ';
$tpl->subject = 'Заказ №{{ORDER_ID}} принят';
$tpl->body    = '<p>Здравствуйте, {{NAME}}!</p><p>Ваш заказ №{{ORDER_ID}} на сумму {{TOTAL}} принят.</p>';
$tpl->params  = [
    'ORDER_ID' => ['desc' => 'Номер заказа', 'required' => '1'],
    'NAME'     => ['desc' => 'Имя клиента',  'required' => '0'],
    'TOTAL'    => ['desc' => 'Сумма заказа', 'required' => '1'],
];
$tpl->active  = 1;
$tpl->save();
```

Отправка:

```php
$mail = Yii::createObject(\Mitisk\Yii2Admin\components\MailService::class);
$ok = $mail->send('new_order', $order->email, [
    'ORDER_ID' => $order->id,
    'NAME'     => $order->name,
    'TOTAL'    => Yii::$app->formatter->asCurrency($order->total),
]);
```

Как работает `send()`:
- Возвращает `false` (и пишет в лог `mail` только slug и класс ошибки — без адресов и значений),
  если шаблон не найден/неактивен, не передан `required`-параметр, SMTP не настроен или недоступен;
  исключений наружу не бросает.
- Все `{{ИМЯ}}` в `subject` и `body` заменяются; без значения — пустой строкой
  (`components/mail/TemplateRenderer`). В теле значения **экранируются** (переносы строк — `<br>`);
  переменная с флагом `'html' => '1'` в `params` (галочка «HTML» в форме шаблона) вставляется как есть —
  для ссылок и кнопок, которые собирает код, а не человек. Тема — одной строкой, до 255 символов.
- Тело оборачивается в макет из `HIDDEN.mail_layout` (должен содержать `{{content}}`),
  редактируется на `/admin/email-template/layout`.
- SMTP берётся из раздела настроек `Mitisk\Yii2Admin\models\MailTemplate`
  (`smtps` для порта 465, иначе `smtp`); `From` = логин + `mailserver_from_name`. Одно соединение
  на процесс (запрос, крон), таймаут 10 с; сервер недоступен — остальные письма процесса сразу `false`
  (без нового ожидания таймаута), сервер отклонил письмо — следующее идёт по новому соединению.
  Долгоживущему воркеру — `MailService::resetConnection()` между задачами.
- Вне прода письма можно отправлять в мейлер приложения (файлы в runtime/mail), а не в SMTP:
  `Yii::$container->set(MailService::class, ['mailer' => 'mailer'])` — действует везде, где сервис
  создаётся через `Yii::createObject()` (в том числе письмо с новым паролем пользователю).

**Письма-события из кода** (`MailService::sendEvent()`): тексты по умолчанию живут в коде, шаблон в
админке создаётся при первой отправке, дальше владелец правит его без деплоя.

```php
use Mitisk\Yii2Admin\components\mail\MailEventInterface;

enum MailEvent: string implements MailEventInterface
{
    case OrderPaid = 'order_paid';

    public function slug(): string { return $this->value; }
    public function label(): string { return 'Заказ оплачен'; }
    public function defaultSubject(): string { return 'Заказ №{{ID}} оплачен'; }
    public function defaultBody(): string { return '<p>{{NAME}}, спасибо! {{BUTTON}}</p>'; }
    public function params(): array
    {
        return [
            'ID' => ['desc' => 'Номер заказа', 'required' => '1'],
            'NAME' => ['desc' => 'Имя', 'required' => '0'],
            'BUTTON' => ['desc' => 'Кнопка', 'required' => '0', 'html' => '1'],
        ];
    }
}

Yii::createObject(MailService::class)->sendEvent(MailEvent::OrderPaid, $email, ['ID' => 7, 'NAME' => $name]);
```
- Шаблона нет — создаётся из кода; `active = 0` — письмо не уходит (`isEnabled($event)` — проверить заранее).
- Пустые тема или тело в админке — берётся текст из кода.
- Флаги `required` и `html` из кода действуют всегда, владелец может добавить свои.

**Чтобы админка знала письма-события проекта** — настройка модуля `mailEvents` (одинаково в web- и
консольном конфиге): классы enum с `MailEventInterface`, объекты событий или callable.

```php
'admin' => [
    'class' => \Mitisk\Yii2Admin\Module::class,
    'mailEvents' => [\app\components\mail\MailEvent::class],
],
```
Тогда список шаблонов заводит письма, которые ещё ни разу не отправлялись, а редактор показывает переменные
события с описаниями из кода (и те, которых нет в тексте), не даёт сменить код шаблона и снять флаги из кода,
предупреждает о переменной, которую сайт не передаёт, и умеет вернуть исходный текст. В `params()` события
можно задать пример значения — ключ `sample` — для предпросмотра и тестового письма.

**Редактор шаблона** (`/admin/email-template/update/`, `create/`; `views/email-template/_form.php`,
`assets/src/admin/email-template.js` и `.css`, префикс `et-`, `EmailTemplateAsset`; страж —
`tests/unit/mail/EmailTemplateEditorTest.php`):
- слева название, выключатель «письмо отправляется», тема и текст (Trumbowyg), ниже переменные; справа —
  предпросмотр и тестовое письмо. Переменная вставляется кликом в место курсора — в тему или в текст;
- переменные формы = из кода события + сохранённые + найденные в теме и теле (`TemplateParams::rows()`).
  У переменной: описание, пример (`sample`), «Обязательна», «HTML». При сохранении лишняя переменная
  (нет в тексте, не из кода, без описания и примера) не хранится; имена — только `\w+`;
- предпросмотр — `POST preview/`: текст из редактора (ещё не сохранённый), примеры вместо переменных
  (`TemplateParams::samples()`: пример → `[описание]` → `[ИМЯ]`, у HTML-переменной без примера — ссылка),
  общий макет; показывается в `iframe` с `sandbox` (скрипты письма не выполняются), ширина «компьютер / телефон»;
- тестовое письмо — `POST test-send/`: уходит то, что сейчас в редакторе, с теми же примерами, тема с
  приставкой «Тест:» (`MailService::sendContent()`); без почтового сервера — понятный отказ;
- после сохранения страница остаётся открытой; удаление шаблона — только POST.

Рекомендуемый паттерн «событие → настраиваемый шаблон»: заведите настройку типа
`mail_template` (§5), чтобы админ выбирал шаблон сам:

```php
$slug = Yii::$app->settings->get('SHOP', 'mail_template_order');
if ($slug) {
    $mail->send($slug, $order->email, [...]);
}
```

Шаблон `new_user_password` (переменная `{{PASSWORD}}`) используется модулем при
отправке нового пароля пользователю; не удаляйте его.

---

## 7. Виджеты дашборда (`/admin/`)

Верхний ряд карточек — классы `yii\base\Widget`. Таблица `admin_widget`: записи с
`user_id = NULL` — «шаблоны», доступные всем; пользователь может скрывать,
переставлять и добавлять виджеты по имени класса (создаются копии с его `user_id`).

**Обычная карточка «число + подпись» — наследник `Mitisk\Yii2Admin\widgets\StatWidget`:**
вёрстку и меню карточки пакет рисует сам, подкласс отдаёт только данные.

```php
final class OrdersTodayWidget extends \Mitisk\Yii2Admin\widgets\StatWidget
{
    public $permission = 'app\models\Order\view';   // по умолчанию 'admin'; null — любой вошедший

    protected function stat(): array
    {
        return [
            'title' => 'Заказов за неделю',
            'icon'  => 'icon-shopping-bag',                 // иконка темы
            'value' => Order::find()->where(['>=', 'created_at', $this->since()])->count(),  // число — «1 234»
            'note'  => 'сегодня: ' . $today,                // необязательно
            'url'   => '/admin/orders/',                    // необязательно: вся карточка — ссылка
        ];
    }
}
```
Регистрация — `AdminRegistry::registerDashboardWidget('OrdersTodayWidget', OrdersTodayWidget::class, 3)` (§3.9a).

Своя вёрстка — обычный виджет, как ниже. Класс:

```php
<?php
namespace app\widgets\admin;

use app\models\Order;
use Yii;
use yii\base\Widget;

final class OrdersTodayWidget extends Widget
{
    public function run(): string
    {
        if (!Yii::$app->user->can(Order::class . '\view')) {
            return '';
        }
        $count = Order::find()->where(['>=', 'created_at', strtotime('today')])->count();
        return $this->render('orders-today', ['count' => $count]);
    }
}
```

Проще всего унаследовать `Mitisk\Yii2Admin\widgets\StatWidget`: он сам рисует карточку и меню
«Переместить / Скрыть», а подкласс отдаёт данные в `stat()`:

```php
final class OrdersTodayWidget extends \Mitisk\Yii2Admin\widgets\StatWidget
{
    public $permission = 'viewReports';   // роль или право; null — любой вошедший

    public static function dashboardTitle(): string
    {
        return 'Заказы за сегодня';        // название в списке «Добавить виджет»
    }

    protected function stat(): array
    {
        return [
            'title' => 'Заказов сегодня', 'icon' => 'icon-shopping-bag', 'value' => 12,
            'trend' => '+3 к вчера',        // плашка рядом с числом
            'note'  => 'на сумму 48 000 ₽', // строка под числом
            'spark' => [4, 7, 5, 9, 6, 9, 12], // столбики по дням, от старого к новому
            'tone'  => 'green',             // blue | green | red | orange | gray
            'url'   => '/admin/orders/',    // вся карточка — ссылка
        ];
    }
}
```

Обязательны `title`, `icon`, `value`; остальное можно не задавать. Встроенные карточки «Пользователи» и
«Защита» сделаны так же. Свою разметку (обычный `yii\base\Widget`) тоже можно: обёртка
`<div class="wg-chart-default dashboard-top-widget-item" data-name="КороткоеИмяКласса">` и меню — как в
`vendor/mitisk/yii2-admin/widgets/views/index/stat.php`.

Регистрация шаблона виджета (миграция):

```php
$this->insert('{{%admin_widget}}', [
    'alias'     => 'OrdersTodayWidget',               // короткое имя класса
    'user_id'   => null,
    'class'     => '\\app\\widgets\\admin\\OrdersTodayWidget', // с ведущим \, как у встроенных
    'ordering'  => 3,
    'published' => 1,
]);
```

**Кто и что может добавить на главную** (`components/DashboardWidgets`, страж —
`tests/unit/widgets/DashboardWidgetsTest.php`). Кнопка «Добавить виджет» показывает список: зарегистрированные
виджеты (шаблоны с `user_id = NULL`) и скрытые пользователем, которых сейчас нет на главной. Название в списке —
статический метод виджета `dashboardTitle(): string` (нет метода — имя класса словами):

```php
public static function dashboardTitle(): string
{
    return 'Заказы за сегодня';
}
```

Добавить произвольный класс по имени может только `superAdminRole`, и только наследника `yii\base\Widget`:
имя класса из запроса больше ни в каком другом случае не превращается в объект. Скрытие — без подтверждения,
виджет сразу появляется в списке на возврат; повторное добавление не создаёт вторую запись. Виджет, который
ничего не вывел (нет права или данных), на главную не добавляется. Скрипт и стили главной —
`assets/src/admin/dashboard.js` и `dashboard.css` (сборка `sh assets/src/build.sh`), сообщения — всплывающие
плашки, без `alert()` и `confirm()`.

Центральный блок дашборда — таблица выбранного пользователем компонента
(`admin_widget_component`), настраивается в UI; кода не требует.

---

## 8. Собственные страницы/контроллеры в админке

Для нестандартных экранов (отчёты, импорт, дашборды) — контроллер проекта,
подключаемый в модуль через таблицу `admin_controller_map` (UI: `/admin/components/` →
«Controller map»).

```php
<?php
namespace app\controllers\admin;

use Mitisk\Yii2Admin\components\ExtAdminController;
use Yii;

class ReportsController extends ExtAdminController
{
    /** Кто открывает экраны: роль/разрешение или список; по умолчанию 'admin', '@' — любой вошедший. */
    public $access = 'viewReports';

    public function actionIndex(): string
    {
        $this->view->title = 'Отчёты';
        $this->view->params['breadcrumbs'][] = 'Отчёты';
        return $this->render('index');   // @app/views/reports/index.php
    }
}
```

Правила:
- Класс **обязан** наследовать `Mitisk\Yii2Admin\components\ExtAdminController`,
  иначе карта его проигнорирует (в лог — warning).
- Доступ — свойство `$access`: по умолчанию роль `admin` (с 1.8.0; раньше пускал любого вошедшего
  в админку). Задаётся в классе или в `config` строки карты: `{"access": ["viewReports", "admin"]}`;
  `'@'` — любой вошедший. Свои правила `behaviors()['access']` по-прежнему работают.
- Возврат после действия — `$this->redirectBack('/admin/reports/')`: берёт `return` из запроса
  только если это локальный путь (`safeReturnUrl()`), иначе — адрес по умолчанию.
- Namespace начинается с `app\controllers\` → вьюхи ищутся в `@app/views/<controller_id>/`.
  Для другого namespace переопределите `getViewPath()`, иначе Yii пойдёт в
  `vendor/mitisk/yii2-admin/views/<controller_id>/`.
- Лейаут админки (меню, шапка, flash) применяется автоматически; доступны классы
  темы (`wg-box`, `tf-button`, `body-title` и т.д.).
- **Вёрстка своих экранов.** Обычная разметка Yii выглядит в стиле темы без её классов: `GridView` с
  классом `table` (умолчание Yii), `DetailView`, `LinkPager`, `ActiveForm` (`form-group`, `form-control`,
  `hint-block`, ошибки), кнопки `btn btn-primary|success|danger|default|outline-*`, `alert alert-*`, `badge`,
  таблица без класса, заголовки, списки, `code`, `pre`, `dl`, `details`. Это слой умолчаний
  `assets/src/admin/base.css` (собирается в `css/base.min.css`, подключается последним в `AppAsset`).
  Достаточно обернуть содержимое в `<div class="wg-box">`. Поля фильтра в ряд —
  `<form class="flex gap10 flex-wrap">`. Свои классы и классы темы сильнее умолчаний.
  Правила слоя: только внутри `.main-content-wrap`; голые теги — только без атрибута `class`;
  блок без класса получает нормальный размер текста, только если внутри него нет элементов с классами.
  Меняете `base.css` — `sh assets/src/build.sh` и проверка, что встроенные страницы админки не сдвинулись.
- `Yii::$app->user` внутри — админский пользователь (`AdminUser`).
- URL: `/admin/<controller_id>/<action>/`. `controller_id` не должен совпадать с
  alias компонентов и зарезервированными именами (§11).

Регистрация и пункт меню (миграция):

```php
$this->insert('{{%admin_controller_map}}', [
    'controller_id' => 'reports',
    'class'         => \app\controllers\admin\ReportsController::class,
    'config'        => null,   // или JSON: {"defaultAction":"index"}
    'enabled'       => 1,
    'created_at'    => time(),
    'updated_at'    => time(),
]);

\Mitisk\Yii2Admin\models\Menu::addToMenu('admin', [
    'text' => 'Отчёты', 'href' => '/admin/reports/', 'icon' => 'fas fa-chart-bar',
    'target' => '_self', 'rule' => 'viewReports', 'title' => '',
]);
```

Карта контроллеров читается из БД при каждом запросе (bootstrap модуля), кэша нет.

---

## 9. SEO-правила (кратко)

Таблица `seo_rules`, UI `/admin/seo-rule/`, компонент `Yii::$app->seo`
(`Mitisk\Yii2Admin\components\SeoManager`). На сайте: в лейауте `Yii::$app->seo->register();`,
в экшене `Yii::$app->seo->setContext(['category_name' => ..., 'count' => ...])`;
в правилах плейсхолдеры `{category_name}`. Подробности и примеры паттернов — в README модуля.

---

## 9a. Панель администратора на сайте (Admin Bar)

Плавающая панель для залогиненного администратора на страницах сайта. Код: `widgets/AdminBar.php`,
`components/AdminBarComponent.php`, `components/AdminBarState.php`, `controllers/BarController.php`,
`assets/src/admin-bar/` (сборка: `sh assets/src/build.sh`, нужен node; собранные файлы — в своей папке
`assets/admin-bar/{js,css}`, её публикует `AdminBarAsset` отдельно от ассетов админки). План и архитектура — `docs/admin-bar.md`.
До 720 px панель компактная: кнопки без подписей, статус записи — цветная точка, «Свернуть» прижата к правому
краю, остальное прокручивается.

**Подключение** — в лейауте сайта перед `</body>`: `<?= \Mitisk\Yii2Admin\widgets\AdminBar::widget() ?>`.
Требуется модуль `admin` в `bootstrap` (он регистрирует `adminUser`, `adminBar`, `blocks` и `pages`). Для неадмина
виджет возвращает пустую строку. Внутри `/admin/` не выводится.

**Контекст из контроллера сайта** (`Yii::$app->adminBar`):

```php
Yii::$app->adminBar->setModel($product);   // чип записи: «Редактировать», «Все», «Добавить» (компонент admin_model или реестр $models)
Yii::$app->adminBar->addAction('export', 'Экспорт', ['url' => '...', 'icon' => 'download', 'target' => '_blank', 'confirm' => '...', 'permission' => 'viewReports']);
Yii::$app->adminBar->addPanel('stats', 'Статистика', [['label' => 'Просмотров', 'value' => 128, 'icon' => 'eye', 'url' => '...']], ['icon' => 'layers', 'url' => '...']);
Yii::$app->adminBar->setContext('key', $value);   // произвольные данные в state.context
```

**Серверные действия** (кнопка → `POST /admin/bar/action`), конфиг компонента:

```php
'adminBar' => [
    'class' => \Mitisk\Yii2Admin\components\AdminBarComponent::class,
    'serverActions' => [
        'warm-cache' => ['label' => 'Прогреть кэш', 'icon' => 'zap', 'permission' => 'manageSystem',
                         'confirm' => 'Запустить?', 'handler' => fn() => 'Готово'],
    ],
],
```
Встроенное действие `clear-cache` (право `manageSystem`).

**Правка на странице:** `AdminBar::editable($model, 'name', $html = null, ['tag' => 'span', 'type' => 'text'])`.
Для посетителя — просто значение. Для админа с правом на правку модели — обёртка
`<span data-ab-model data-ab-id data-ab-attr data-ab-type data-ab-label>`; модель должна быть компонентом
`admin_model` (право `{FQCN}\update`) или встроенной моделью из реестра `$models` (её `permissions.update`).
- Тип `text` правится на месте: `POST /admin/bar/attribute` (`model`, `id`, `attr`, `value`) → атрибут должен быть
  в `safeAttributes()` у компонента `admin_model` или в списке `attributes` у встроенной модели
  (`AdminBarComponent::editableAttributes()`); `validate([$attr])`, сохранение вместе с `updated_at`/`updated_by`
  (если они есть), `AuditService::log`.
- Остальные типы (`html` и др.) у встроенной модели открывают её форму админки в модалке: обёртка получает
  `data-ab-edit` (адрес `routes.update` с `modal=1`) и `data-ab-key`; после сохранения форма шлёт
  `postMessage({type: 'ab-block-saved', key})`, и бар подменяет обёртки с этим ключом. У компонента `admin_model`
  такие типы правятся только в админке.

В client-режиме обёртка выводится всегда (страница одинакова для всех), права проверяются при сохранении.

**Реестр встроенных моделей** `AdminBarComponent::$models` — модели, которых нет в `admin_model`, но с которыми
бар работает: чип контекста, `editable()`, эндпоинт `attribute`, модалка с формой. Модуль регистрирует `Page`
(§9c); сайт дописывает свои в конфиге компонента:

```php
'adminBar' => [
    'class' => \Mitisk\Yii2Admin\components\AdminBarComponent::class,
    'models' => [
        \app\models\Product::class => [
            'alias' => 'product', 'name' => 'Товары', 'label' => 'name',
            'attributes' => ['name', 'price'],   // правка на месте; нет списка — ничего
            'permissions' => ['view' => 'viewProducts', 'update' => 'editProducts', 'create' => 'editProducts'],
            'routes' => ['index' => '/catalog/admin/index', 'update' => '/catalog/admin/update', 'create' => '/catalog/admin/create'],
        ],
    ],
],
```

`describe()`, `isManaged()`, `canUpdate()`, `editableAttributes()` и `editable()` сначала смотрят в реестр, потом в
`admin_model`. Форма по `routes.update` должна понимать `modal=1` и после сохранения слать `postMessage` с `key`
вида `<alias>:<id>`.

**SEO-панель** добавляется сама для ролей `admin`/`superAdminRole`: правило `seo_rules`, сработавшее
для URL (`SeoManager::findRule()`), его title/description/keywords/robots/OG с длиной в символах и
ссылка на правку; нет правила — ссылка «Создать правило для этой страницы»
(`/admin/seo-rule/create/?pattern=^/path$`). В server-режиме ещё и фактический `View::$title`.
Своя панель с `id = 'seo'` (через `addPanel` или `EVENT_BUILD`) заменяет встроенную.

**Режимы просмотра** (пункты в меню аккаунта; JS ставит cookie `ab_guest` / `ab_drafts` и перезагружает
страницу; флаги действуют только вместе с `isAdmin()`):

```php
// Черновики: сайт сам решает, что считать черновиком. Для посетителя — false без запросов к БД.
public function published(): static   // в ActiveQuery модели сайта
{
    return Yii::$app->adminBar->showDrafts() ? $this : $this->andWhere(['status' => Status::Published->value]);
}
Yii::$app->adminBar->isGuestView();   // «Смотреть как гость»: панель свёрнута в кнопку выхода, editable() отдаёт чистое значение
```

Тумблер «Черновики» появляется на страницах, вызвавших `showDrafts()`; в client-режиме (состояние
собирается отдельным запросом) — только при `'draftsToggle' => true` в конфиге компонента `adminBar`.
С полностраничным кэшем черновики работать не могут: кэш не различает cookie.

**Расширение состояния** (панели, бейджи, действия из любого кода, напр. в `bootstrap`):

```php
\yii\base\Event::on(\Mitisk\Yii2Admin\components\AdminBarState::class,
    \Mitisk\Yii2Admin\components\AdminBarState::EVENT_BUILD,
    function (\Mitisk\Yii2Admin\components\AdminBarBuildEvent $e) {
        $e->state->badges['orders'] = 3;
        $e->state->panels[] = ['id' => 'seo', 'label' => 'SEO', 'icon' => 'search', 'items' => [['label' => 'Title', 'value' => '...']]];
    });
```

**Иконки** (имена для `icon`): home, edit, plus, list, refresh, search, menu, x, chevron, user, logout, sun, moon,
minus, update, check, alert, external, settings, layers, eye, command, grid, zap, trash, mail, file, users, bell,
star, folder, calendar, link, download, upload, info, clock, shield, tool, keyboard. Неизвестное имя → zap.

**Эндпоинты** `/admin/bar/state` (GET, client-режим; гостю 401), `/admin/bar/action` (POST), `/admin/bar/attribute` (POST),
`/admin/bar/block` (POST, текстовые блоки, §9b). Адреса в состоянии бара строит `Url::to()` без слеша на конце:
со слешем `UrlNormalizer` сайта отвечает 301, и POST превращается в GET. Маршруты исключены из редиректа на логин.
Алиас `bar` зарезервирован.

**Настройки** (раздел `ADMIN`): `bar_enabled` (boolean), `bar_mode` (`server`|`client`), `bar_position` (`bottom`|`top`).
Личные предпочтения (тема, свёрнута, позиция) — в `localStorage` браузера.

**JS-API:** `window.AdminBar.boot(state, {css})`, событие `admin-bar:ready` на `document`, экземпляр
`window.AdminBar.instance` (`toast(text, type)`, `openPalette()`). Панель живёт в Shadow DOM элемента `<admin-bar>`,
стили сайта на неё не влияют. Горячие клавиши: `Ctrl+K`, `Alt+Shift+A`.

---

## 9b. Контент: текстовые блоки

С версии 1.9 контент расположен в `modules/content` и подключается как подмодуль `admin/content`.
Классы с прежним пространством имён `Mitisk\\Yii2Admin` находятся в `modules/content/legacy`. Модуль
собирается в отдельный Composer-пакет `mitisk/yii2-admin-content`. Если пакет установлен, админка
использует его копию. Действующие проекты на 1.9 также могут использовать встроенную копию.
[Настройка и миграции](modules/content/README.md).

На проектах без раздела «Контент» задайте `enableContent => false` в конфигурации модуля `admin`.
Редакторы и сервисы контента из админки не подключаются. Виджет `ContentBlock` выводит `default`,
если сервис `blocks` не задан приложением. Настройку можно задать одинаково в веб- и консольном конфиге.

Встроенный раздел админки «Контент» → «Текстовые блоки» (`/admin/content-block/`), секция сайдбара
видна при праве `viewContent`. Код: `enums/BlockType.php`, `dto/{LinkValue,ImageValue}.php`,
`components/content/{BlockValueCodec,BlockRenderer,BlockImageStorage}.php`, `components/ContentBlockService.php`
(`Yii::$app->blocks`), `models/{ContentBlock,ContentBlockSearch}.php`, `models/query/ContentBlockQuery.php`,
`models/forms/ContentBlockForm.php`, `controllers/ContentBlockController.php`, `widgets/ContentBlock.php`,
`modules/content/views/content-block/*`, `assets/ContentBlockAsset.php`. Миграции в `modules/content/migrations`:
`m261010_120000_create_content_block_table`,
`m261010_120100_add_content_rbac`, `m261011_120000_remove_content_block_lists`.

**Вывод на сайте** (тип — `BlockType::Text|Html|Image|Link`):

```php
use Mitisk\Yii2Admin\widgets\ContentBlock;
use Mitisk\Yii2Admin\enums\BlockType;

<?= ContentBlock::widget(['key' => 'header.phone', 'name' => 'Телефон в шапке', 'default' => '+7 (495) 000-00-00']) ?>
<?= ContentBlock::widget(['key' => 'home.intro', 'type' => BlockType::Html, 'default' => '<p>Текст</p>']) ?>
<?= ContentBlock::widget(['key' => 'home.banner', 'type' => BlockType::Image, 'contentOptions' => ['class' => 'img-fluid']]) ?>
<?= ContentBlock::widget(['key' => 'footer.offer', 'type' => BlockType::Link, 'default' => ['text' => 'Оферта', 'url' => '/offer']]) ?>
```

Типа «Список» нет (удалён миграцией `m261011_120000_remove_content_block_lists`): повторяющиеся
пункты делайте компонентом админки или несколькими блоками.

Опции виджета: `key` (`[a-z0-9._-]`, начинается с буквы или цифры, до 128), `type`, `default`, `name`, `hint`,
`group` (пусто — первая часть ключа), `tag` (по умолчанию span для text/link, div для html/image), `options`
(атрибуты обёртки), `contentOptions` (атрибуты `<a>`/`<img>`), `nl2br`.

**Значения без разметки:** `Yii::$app->blocks->get($key, $default)` (строка или DTO),
`->link($key)` (`LinkValue|null`), `->imageUrl($key)`.

**Поведение.** Нет блока в БД — создаётся из `default` с `from_code = 1`. Выключенный блок выводит пустую строку.
Удаление блока = сброс: если ключ ещё в шаблоне, блок вернётся со значением из кода. Все блоки читаются одним
запросом и кэшируются с `TagDependency('content-block')`, любое изменение сбрасывает тег. Нет таблицы
(миграции не применены) — выводится `default`, warning в лог. HTML-блоки чистит `HtmlPurifier`, URL ссылок
проверяет `LinkValue::isSafeUrl()` (запрещены `javascript:`, `data:`, `//host`). Картинки — в таблице `file`
(`class_name = ContentBlock`, `item_id = id блока`).

**Права и роль** (миграция `m261010_120100_add_content_rbac`): `viewContent` (раздел и список), `editContent`
(значения, включение и выключение блока, правка через Admin Bar), `manageContent` (создание, удаление, ключ,
название, тип, группа, подсказка). Роль `contentManager` = `accessAdmin` + три права; роль `admin` получает
три права. Те же права действуют для страниц (§9c).

**Admin Bar.** Администратору с `editContent` блок оборачивается в `data-ab-block|data-ab-type|data-ab-label`.
Текст правится на месте (`POST /admin/bar/block`, `key`, `value`), остальные типы — модальное окно
`/admin/content-block/update?modal=1&key=…`; после сохранения iframe шлёт `postMessage({type: 'ab-block-saved', key})`,
панель перечитывает страницу и подменяет блок. Панель «Блоки на странице» и группа палитры `Ctrl+K`.
Код правки грузится отдельным файлом `admin-bar-blocks.min.js` при первой правке.

**Шорткоды:** `[block key="home.intro"]` вставляет блок в текст страницы (§9c). Несуществующий ключ даёт
пустую строку, а не создаёт блок (`ContentBlockService::renderIfExists()`).

---

## 9c. Контент: страницы

Раздел «Контент → Страницы» (`/admin/page`): дерево страниц с иерархическими адресами
(`about/team`), статусами, отложенной публикацией, шаблонами, SEO-полями и автоматическими
редиректами при смене адреса. Подключать ничего не нужно: модуль сам регистрирует компонент `pages`
(в `init()`, если сайт не задал свой), URL-правило, `sitemap.xml` и фронтовый контроллер (в `bootstrap`).

**Файлы:** `models/{Page,PageRedirect}.php`, `models/query/PageQuery.php`, `models/forms/PageForm.php`,
`models/PageSearch.php`, `enums/PageStatus.php`, `components/PageService.php`, `components/PageUrlRule.php`,
`components/pages/{PagePath,PageTree,PageHtmlPurifier,PreviewToken,TemplateFinder,PageSitemapEvent}.php`,
`components/content/ShortcodeService.php`, `controllers/PageController.php` (админка),
`controllers/front/PageController.php` (сайт), `views/page/*`, `views/front/page/default.php`,
`assets/PageAsset.php`, `assets/js/page/page.min.js`. Миграция `m261012_120000_create_page_tables`.

**Таблицы:** `page` (`parent_id`, `slug`, `path` — полный адрес без слешей по краям, уникальный; `title`,
`excerpt`, `body`, `template`, `status`, `published_at`, `sort`, SEO-поля `seo_title|seo_description|seo_keywords|
canonical|noindex`, `og_image_id`) и `page_redirect` (`from_path` → `to_path`, `code`, `page_id`, `hits`,
`last_hit_at`).

**Как открывается страница.** `PageUrlRule` стоит первым в `urlManager` и совпадает только с адресами из карты
страниц (один запрос, кэш по тегу `page`). Остальные адреса уходят дальше по правилам сайта. Каноничный
адрес — `path` плюс окончание адресов сайта (`suffix` его `urlManager`, `PageService::urlSuffix()`): при
`suffix '/'` страница живёт на `/about/`, а `/about` и другой регистр дают 301. Старый адрес из `page_redirect`
даёт 301 на новый (тоже с окончанием). Ссылки — только через `Yii::$app->pages->url()` или `Page::getUrl()`.
Страницу можно сохранить и из консоли (миграции, команды): автор правки там пустой. Карта сайта —
`/sitemap.xml`: опубликованные страницы без `noindex` плюс записи из события `PageService::EVENT_SITEMAP`.
Если у сайта уже есть правило `sitemap.xml`, модуль своё не добавляет. Нет таблиц (код обновили, миграции
ещё не прошли) — карта пустая и пишется warning, сайт и страница обновления админки открываются.

**Статусы** (`enums/PageStatus`): `draft`, `published`, `archived`. Опубликованная страница с `published_at`
в будущем видна с этого момента без сброса кэша: время проверяется на каждом запросе. Черновик и
запланированная страница отдают гостю 404. Администратор с `viewContent` видит их с `Cache-Control: private,
no-store`; в режиме бара «Смотреть как гость» — 404, как гость. Ссылка предпросмотра для внешних людей —
HMAC-токен со сроком `PageService::$previewTtl` (сутки), в БД не хранится. Ключ подписи —
`request.cookieValidationKey`; если он пуст, ссылки предпросмотра отключены. Архивная страница отдаёт 404 всем.

**Адреса и редиректы.** `slug` — `a-z0-9-`, кириллица транслитерируется (`PagePath::slugify`). Корневая
страница не может занять сегмент модуля, контроллера сайта, `controllerMap`, правила `urlManager` сайта
(`'login' => ...`, `<module:(partner|cabinet)>`) или служебный (`admin`, `sitemap`, `assets`, ... —
`PagePath::RESERVED`, `PageService::reservedSegments()`). Смена `slug` или родителя пересчитывает `path`
у всей ветки и пишет редиректы со старых адресов; цепочки схлопываются, петли удаляются. Удаление страницы
удаляет её ветку и редиректы на неё. Сохранение и удаление идут в транзакции (`Page::transactions()`).

`Page::beforeSave()` — последняя линия защиты для любого пути записи, включая `save(false)` из кода сайта:
родитель должен существовать и не быть самой страницей или её потомком, корневой адрес не должен быть
зарезервирован. При нарушении `save()` возвращает false, причина — в `getErrors()`.

**Шаблоны** — файлы `@app/views/page/<имя>.php` с докблоком `/** @title Название */`. Файлы на `_` — частичные,
в список не попадают. Нет папки или файла — шаблон модуля `views/front/page/default.php`. В шаблон приходят
`$page` (`Page`) и `$content` (готовый HTML тела: шорткоды выполнены, у `h2/h3` проставлены `id="h-N"`).
Лейаут — лейаут сайта.

```php
<?php
/** @title Обычная страница */
/** @var Mitisk\Yii2Admin\models\Page $page */
/** @var string $content */
use Mitisk\Yii2Admin\widgets\AdminBar;
use yii\widgets\Breadcrumbs;
?>
<div class="container py-4">
    <?= Breadcrumbs::widget(['links' => Yii::$app->pages->breadcrumbs($page)]) ?>
    <h1><?= AdminBar::editable($page, 'title') ?></h1>
    <?= AdminBar::editable($page, 'body', $content, ['tag' => 'div', 'type' => 'html']) ?>
</div>
```

**API** `Yii::$app->pages` (`components/PageService`):

| Метод | Что делает |
|---|---|
| `find($path, $onlyLive = true)` | страница по адресу (`about/team`) или `null` |
| `get($id)` | страница по id с кэшем на запрос |
| `url($pathOrPage, $params = [])` | адрес страницы через `Url::to(['/page/view', 'path' => ...])` (id контроллера — `$controllerId`) |
| `tree($onlyLive = true)` | дерево `[{item, children, depth}]` для меню |
| `breadcrumbs($page)` | ссылки для `yii\widgets\Breadcrumbs`; неопубликованного родителя гость не видит |
| `templates()` | `['имя' => 'Название']` из папки шаблонов |
| `shortcodes()` | `ShortcodeService` для регистрации своих шорткодов |
| `renderBody($page)` | HTML тела с выполненными шорткодами (для своего контроллера) |
| `canPreview($id, $token)` | можно ли показать неопубликованную страницу: токен или админ с `viewContent` |
| `previewUrl($page)` | ссылка предпросмотра с токеном; без ключа подписи — обычный адрес |
| `sitemapEntries()` | записи карты сайта |
| `invalidate()` | сбросить кэш карты адресов и редиректов |

Для выборок в коде сайта — `PageQuery`: `Page::find()->published()->children($id)->ordered()->all()`.
`published()` учитывает `published_at`; `visible()` — для гостя то же, для админа с `viewContent` ещё и черновики
(без архива); `byPath()`, `roots()`, `light()` (без `body`).

**Шорткоды** в тексте страницы: `[block key="..."]` — текстовый блок; `[page slug="about/team" text="..."]` — ссылка
на страницу по её полному адресу (неопубликованная — просто текст); `[children]` или `[children of="about"]` —
список дочерних страниц; `[toc]` — оглавление по `h2/h3`. Содержимое `<pre>` и `<code>` не обрабатывается, ошибка обработчика
даёт пустую строку и warning в лог. Свой шорткод регистрируют до рендера, например в `bootstrap` сайта:

```php
Yii::$app->pages->shortcodes()->register('phone', fn(array $a): string =>
    Html::a(Html::encode($a['text'] ?? '+7 495 000-00-00'), 'tel:+74950000000'));
```

**Безопасность HTML.** Тело страницы чистится `HtmlPurifier` при сохранении (`PageHtmlPurifier`). `iframe`
разрешён только с хостов из настройки `pages_iframe_hosts` (по умолчанию `youtube.com, youtu.be, vk.com,
vkvideo.ru, rutube.ru, yandex.ru, google.com`, поддомены тоже); остальные вырезаются.

**Права:** `viewContent` — список и черновики на сайте; `editContent` — заголовок, текст, SEO, статус,
публикация, ссылка предпросмотра, правка через Admin Bar; `manageContent` — ещё создание, удаление,
копирование, слаг, родитель, шаблон и порядок. Те же права, что у текстовых блоков (§9b), отдельной роли нет.

**Список в админке** — общий `GridView` модуля с `ArrayDataProvider` из `PageSearch::search()`. Без фильтра — дерево
с отступами (глубина в `PageSearch::$depths`), с поиском или фильтром по статусу и шаблону — плоский список по
адресу. Клик по бейджу статуса публикует или снимает с публикации (`editContent`), как тумблеры в других списках.
Кнопки: открыть на сайте, редактировать, дублировать, создать вложенную, удалить (с подтверждением; удаляет ветку).

**Настройки.** Для проектов, где страницы редактируются в админке и используются через API, задайте
`enablePublicPages => false` в конфигурации модуля `admin`. Сервисы и редакторы контента остаются доступны.
Публичный контроллер, правило страниц и встроенный `sitemap.xml` не регистрируются.
В остальных проектах настройка `ADMIN.pages_enabled` управляет публичными страницами и предпросмотром.
`ADMIN.pages_iframe_hosts` задаёт разрешённые хосты для `iframe` через запятую.

**Admin Bar.** `Page` зарегистрирована в `AdminBarComponent::$models` (§9a), поэтому на странице бар
показывает чип со статусом, кнопки «Опубликовать» / «Снять с публикации» и «Редактировать». Заголовок
правится на месте (в реестре `'attributes' => ['title']`: слаг, родитель и статус через эндпоинт
`attribute` не меняются), текст — в модалке с формой. В палитре `Ctrl+K` есть поиск по страницам. На 404 у
`manageContent` есть действие «Создать страницу /адрес»: форма откроется с заполненными родителем и `slug`.

**SEO.** Сначала срабатывают правила `SeoManager`, затем поля страницы перекрывают их под теми же ключами:
`title`, `description` (пусто — анонс, затем начало текста), `keywords`, `robots`, `canonical`, `og:*`.
Лейаут сайта должен регистрировать свои `description` и `keywords` с ключами, иначе мета-теги задвоятся:

```php
$this->registerMetaTag(['name' => 'description', 'content' => '...'], 'description');
```

**Контроллер страниц.** Фронтовый контроллер регистрируется в `controllerMap` под id
`PageService::$controllerId` (`page`). В адресах этот id не виден. Если у сайта есть обычный
`app\controllers\PageController`, модуль его не перекрывает и регистрирует свой под id `content-page`.
Подменить контроллер страниц — задать `controllerMap['page']` в конфиге сайта; он должен принимать
`actionView(int $id)`, `actionRedirect(string $to, int $code)` и `actionSitemap()` — их маршруты отдают
`PageUrlRule` и правило `sitemap.xml`.

---

## 9d. Защита: связка с mitisk/yii2-lightweight-waf

WAF — отдельный необязательный пакет (`composer require mitisk/yii2-lightweight-waf`, подключается в
`web/index.php` до Yii). Админка от него не зависит:

- **пакета нет** — ничего не меняется: ни пункта меню, ни раздела (`/admin/waf/` отвечает 404);
- **пакет есть (2.1+)** — в «Настройках» сам появляется пункт «Защита» (`/admin/waf/`, роль `admin`),
  на дашборде — карточка `WafStatWidget`; миграции в проекте не нужны;
- **пакет старее 2.1** — раздел показывает подсказку «обновите пакет», WAF работает по-прежнему;
- **пакет есть, но не вызван в `index.php`** — раздел предупреждает и показывает строку подключения.

Раздел: режим (включён, наблюдение, бессрочная блокировка, срок), шаблоны (встроенные галочками и свои),
белый список, каптча, проверка адреса; заблокированные адреса (разблокировать, в белый список, заблокировать
вручную); журнал срабатываний. Доверенные прокси и путь хранилища показываются, но меняются только в коде.

Если WAF поддерживает учёт 404, в «Режиме» можно задать порог разных путей и окно в секундах.
Порог 0 выключает правило. Список блокировок фильтруется по IP или сети и причине.
Новые срабатывания «Повторные 404» показывают число уникальных путей, окно и до десяти
последних путей без строки запроса в журнале и списке блокировок.

Настройки, блокировки и журнал открываются по `?tab=settings|blocks|events`. При действиях
со списком блокировок сохраняются фильтры и страница. Проверка пути и поиск по последним
событиям отправляют текст через POST, чтобы он не попал в URL при включённом `matchQuery`.

**Как это работает.** WAF не ходит в базу, поэтому настройки пишутся в его файл
`runtime/waf_blocks/settings.php` через `Mitisk\Waf\WafControl` и действуют со следующего запроса, перекрывая
конфиг из `index.php`. Копия лежит в настройке `HIDDEN.waf_settings`: если папку `runtime` очистили при
выкладке, файл возвращается при первом же заходе администратора в админку (`WafBridge::heal()` в
`Module::beforeAction`). До этого захода WAF работает по конфигу из `index.php`.

**Код:** `components/WafBridge.php` (определение пакета, доступ к `WafControl`, сохранение и восстановление),
`controllers/WafController.php`, `views/waf/`, `widgets/WafStatWidget.php`, пункт меню — в
`widgets/views/menu.php`. Классы пакета WAF используются только после проверки `WafBridge::isSupported()`:
без пакета ни один из этих файлов не обращается к `Mitisk\Waf\*`.

**Из своего кода проекта:** `WafBridge::isRunning()`, `WafBridge::control()->block($ip, 3600, 'спам в формах')`,
`->unblock($ip)`, `->events()`, `->stats()`. Перед вызовом — `WafBridge::isSupported()`.

**Список блокировок** (с WAF 2.2, `WafControl::API >= 2`): счётчик без чтения файлов, список по 50 на
странице (`?blocksPage=N`), «Снять все блокировки» (`POST /admin/waf/unblock-all/`; поставленные вручную
остаются, если не отмечено «снять и ручные»), поле «Потолок числа блокировок» (`maxBlocks`) и предупреждение
при включённой бессрочной блокировке. С WAF 2.1 раздел работает по-старому: первые 300 записей, без кнопки.

**Защита от самоблокировки:** свой шаблон не сохранится, если под него попадает главная или адрес админки;
свой адрес нельзя заблокировать вручную; на странице виден адрес администратора глазами WAF и есть кнопка
«Добавить мой адрес» в белый список. Если сайт стоит за прокси, а в `index.php` не заданы `trustedHeaders` и
`trustedProxies`, раздел предупреждает: для WAF все посетители — один адрес.

---

## 9e. Вход в админку и код из приложения (2FA)

Три способа входа (`user.auth_type`, константы `LoginForm`): `PASSWORD = 0` — только пароль,
`MFA_PASSWORD = 1` — пароль и код из приложения-аутентификатора (TOTP), `MFA = 2` — только код.
Код: `models/LoginForm.php`, `controllers/DefaultController::actionLogin()` и `actionCheckUser()`,
`components/MfaHelper.php` (TOTP), `components/MfaSetup.php` (подключение приложения), экран —
`views/default/login.php`, `assets/src/admin/login.js` и `login.css`.

**Шаги входа.** Логин (или email) → пароль → код. Экран кода отдельный: после верного пароля сервер
запоминает в сессии id пользователя (`LoginForm::MFA_STEP_SESSION_KEY`, на `MFA_STEP_TTL` = 5 минут) и
отдаёт страницу, где есть только шесть цифр — без полей логина и пароля. Неверный код оставляет на этом
шаге, пароль заново не спрашивается; пять неверных кодов подряд или истёкшее время возвращают к логину.
Всю проверку делает `LoginForm::attempt()` (результат — `RESULT_DONE | RESULT_CODE_STEP | RESULT_RETRY`,
шаг для экрана — `$step`); `login()` оставлен как обёртка.

**Правила, которые нельзя ломать** (страж — `tests/unit/auth/LoginTest.php`):
- Пустое значение не считается пройденной проверкой. Пароль проверяется только у типов с паролем, код —
  только у типов с кодом; у «только код» пароль не принимается вовсе. Новый способ входа (ссылка, OAuth)
  обязан сам отказывать аккаунту с включённым кодом.
- Лимит попыток проверяется до сверки пароля или кода: `MAX_ATTEMPTS` неудач с адреса — пауза
  `BLOCK_DURATION`; верные данные во время паузы не пускают. Отдельно `MAX_CODE_FAILURES` неверных кодов
  на аккаунт с любых адресов (иначе вход «только код» перебирается с разных адресов).
- Один код принимается один раз (`MfaHelper::matchTimeSlice()` + кэш последнего шага).
- `check-user` отвечает только «дальше пароль» или «дальше код»: несуществующий, заблокированный и
  аккаунт с двумя шагами выглядят одинаково. О блокировке говорится после верного пароля или кода.
- Лимиты и «код уже использован» живут в `Yii::$app->cache`: кэш должен быть общим для всех процессов
  сайта (FileCache, Redis), с `ArrayCache` или `DummyCache` защиты от перебора нет.

**Подключение приложения в карточке пользователя** (`/admin/user/update/`, страж —
`tests/unit/auth/UserMfaFormTest.php`). Секрет рождается на сервере (`MfaSetup::secret($userId)`), до
подтверждения лежит в сессии открывшего форму и попадает в базу только после верного кода из приложения
(`AdminUser::saveUser()`): включить вход по коду, не настроив приложение, нельзя. `mfa_secret`,
`password_hash` и `image` из запроса не принимаются. Действующий секрет в страницу не выводится — только
статус «Приложение подключено» и «Подключить заново» (новый секрет, старый действует до подтверждения).
Переход на «только пароль» удаляет секрет; переход на «только код» гасит пароль, а возврат к паролю
требует задать новый. QR-код рисует браузер (`assets/src/admin/user-form.js`, библиотека
`assets/src/lib/qrcode-generator.mjs`, MIT): ссылка `otpauth://` с секретом не уходит ни на какой сервер —
внешние генераторы QR не подключать.

Стили и скрипты входа и формы пользователя правятся в `assets/src/admin/` и собираются
`sh assets/src/build.sh` (в git попадают и исходник, и `.min`).

---

## 9f. Планировщик задач (Cron)

Раздел `/admin/cron/` (только `superAdminRole`): консольные команды проекта по расписанию, без правки crontab
на сервере. Код: `models/{CronTask,CronLog}.php`, `components/cron/{CronExpression,CronRunner,ProcessLauncher}.php`,
`controllers/CronController.php` (админка), `commands/CronController.php` (консоль), `views/cron/*`. Миграция
`m261125_120000_create_admin_cron_tables` (таблицы `admin_cron_task`, `admin_cron_log`, настройки `CRON`).
Страж — `tests/unit/cron/CronTest.php`.

**Подключение на сервере** — одна строка crontab, дальше всё в админке:

```
* * * * * cd /path/to/project && php yii admin/cron/run >/dev/null 2>&1
```

Нужен модуль `admin` в консольном конфиге (§2.2). Пока диспетчер не запускался дольше трёх минут, раздел
показывает эту строку с путём проекта.

**Задачи из кода проекта** (`Module::$cronTasks`, `components/cron/CodeTasks`) — для расписания, которое должно
жить в git и под тестами (очистка данных по политике, ночные пересчёты). Задаётся одинаково в web- и консольном
конфиге модуля — списком или callable:

```php
'admin' => [
    'class' => \Mitisk\Yii2Admin\Module::class,
    'cronTasks' => [\app\components\cron\CronSchedule::class, 'adminTasks'],   // или массив описаний
],
// описание задачи:
['key' => 'account-purge', 'name' => 'Очистка удалённых аккаунтов', 'command' => 'account/purge',
 'schedule' => '30 1 * * *', 'timeout' => 0, 'log' => 'all' /* или 'failures' */]
```

`key` — постоянный ключ (латиница, `.`, `-`, `_`), по нему строка в `admin_cron_task` (`code_key`) хранит
состояние и журнал. `timeout` по умолчанию 0 — без лимита; `log => 'failures'` — в журнале остаются ошибки и
последний успешный запуск (для задач «каждую минуту»). При каждом запуске диспетчера и открытии раздела
`CodeTasks::sync()` приводит строки к коду: новые создаёт, изменённые правит (правка в базе не переживёт
следующий запуск), убранные из кода удаляет вместе с журналом; задача с ошибкой в описании пропускается,
её строка остаётся, ошибка видна в разделе. В админке задачу из кода не выключить, не изменить и не удалить
(403) — только «Запустить сейчас» и журнал; помечена «из кода».

**Задача** из админки — название, команда, расписание, лимит времени (0 — без лимита), журнал, «включена». Команда — маршрут консоли Yii вида
«контроллер/действие» и аргументы (`catalog/reindex --force=1`), не строка для shell: диспетчер запускает
`php yii <маршрут> <аргументы>` через `proc_open` массивом, без командной оболочки. Маршруты `admin/cron/*`
запрещены. Расписание — пять полей cron (`*`, списки, диапазоны, шаг; 0 и 7 — воскресенье; имён месяцев и
дней нет), время — по часовому поясу приложения. В форме есть готовые варианты и «своё расписание».

**Диспетчер** (`CronRunner::run()`): под замком `@runtime/admin-cron/claim.lock` забирает минуты от последней
обработанной (`HIDDEN.cron_last_minute`) до текущей — пропущенные (сервер или крон стоял) догоняются, но не
старше часа (`CATCH_UP_SECONDS`), первый вызов берёт только текущую минуту, минуту обрабатывает ровно один
вызов даже при двух строках в crontab. Задачи, которым пора, собираются в группы по первой подходящей минуте:
группы идут по очереди (ночной порядок при догоне сохраняется), задачи группы — параллельно, отдельными
процессами (`php yii <команда>`, вывод через временный файл). «Запустить сейчас» ставит `run_requested_at`,
задача уходит в группу текущей минуты. Пока задача идёт, процесс диспетчера держит её замок
`@runtime/admin-cron/task-<id>.lock` — вторая копия не стартует, а упавший диспетчер замок отпускает сам.
Итог — `ok | fail | timeout` — в `admin_cron_task.last_*` и строкой в журнале.

**Журнал чистит себя сам** при каждом вызове диспетчера: записи старше `CRON.log_days` дней (14) и всё сверх
`CRON.log_rows` последних запусков на задачу (200) удаляются; вывод команды хранится обрезанным до
`CronRunner::OUTPUT_LIMIT` байт (конец вывода, там обычно ошибка). Сроки — «Настройки → Планировщик».

Задачу из кода (миграцией) добавляют через AR: `new CronTask(['name' => ..., 'command' => 'cache/flush-all',
'schedule' => '0 3 * * *'])` + `save()` — валидация та же, что в форме.

---

## 9g. Журналы: действия и ошибки сайта

Раздел `/admin/log/` — две вкладки. Код: `controllers/LogController.php`, `views/log/index.php`,
`components/audit/{AuditActions,AuditPresenter}.php`, `components/log/{SystemLog,LogParser,LogMask}.php`,
`assets/LogAsset.php`, исходники экрана — `assets/src/admin/log.js` и `log.css` (префикс `lg-`,
сборка `sh assets/src/build.sh`). Стражи — `tests/unit/log/AuditJournalTest.php` и `LogParserTest.php`.

**«Действия»** (право `viewReports`) — лента `admin_audit_log` по дням: кто, что сделал, с какой записью;
в раскрытой записи — изменённые поля, время, IP и браузер. Фильтры: период (сегодня, 7 и 30 дней или свои
даты — они важнее периода), пользователь, действие, раздел, поиск по названию записи, её номеру и изменённым
значениям.

- **Свои действия проекта.** `AuditService::log('block', $user, $old)` пишет действие с любым кодом
  (до 16 символов). Название — в конфиге модуля, иначе в ленте виден код:

```php
'admin' => [
    'class' => \Mitisk\Yii2Admin\Module::class,
    'auditActions' => [
        'block' => ['label' => 'заблокировал', 'tone' => 'red'],   // tone: green | blue | red | orange | gray
        'awards' => 'изменил награды',
    ],
],
```

  Фильтр «Действие» строится из кодов, которые есть в журнале. Событие без записи-модели (массовая
  операция, консоль) — `AuditService::event($action, $modelClass, 'что произошло')`.
- **Раздел и ссылка на запись** (`AuditPresenter`): компонент админки с этим классом модели → компонент
  с той же таблицей (проект пишет в журнал свою модель, а раздел заведён на её подкласс) → встроенные
  модели пакета → короткое имя класса. Отдельной настройки нет.
- **Изменения** показываются с подписями полей (подписи раздела, `label` поля формы, `attributeLabels()`
  модели) и читаемыми значениями: поле `posted` — «Да / Нет», `date` и колонки на `_at` / `_date` / `_time`
  с unix-временем — дата, `select` — подпись варианта, `user` и колонки на `_by` — имя пользователя.
- **Секреты в журнал не пишутся:** значение поля, имя которого похоже на пароль, ключ или токен
  (`AuditPresenter::isSensitive()`), заменяется на `AuditService::HIDDEN_VALUE` — видно только, что поле
  менялось. Старые записи с такими полями при показе скрываются.
- **Очистка** (`superAdminRole`): «оставить записи за последние N дней» из `LogController::KEEP_DAYS`
  или удалить все; сама очистка пишется в журнал действием `audit_clear`.

**«Ошибки сайта»** (только роль `admin`: в логе стеки, пути и данные запросов) — лог приложения
(`logFile` первого `FileTarget`, по умолчанию `@runtime/logs/app.log`) вместе с архивными файлами
`app.log.1…`, от новых к старым, не больше `SystemLog::BUDGET` (4 МБ) за показ.

- Вид «Проблемы»: одинаковые записи — одной строкой со счётчиком, временем первой и последней и последними
  случаями (когда, пользователь, IP, страница). Одинаковость — уровень, категория, класс исключения, место
  и текст без чисел, хешей и скрытых ключей (`LogParser::normalize()`). Вид «Подряд» — все записи, по 100.
- Статусы проблем «Новая», «В работе», «Решена» хранятся в `admin_log_issue_status`.
  При новом случае решённая проблема снова видна в открытых, даже если активный поиск
  не показывает сам новый случай. Статус меняется через `POST /admin/log/issue-status/`.
- «Ошибки посетителей» — исключения `HttpException` с кодом 4xx (не найдено, нет доступа, слишком часто):
  в счётчик «Ошибки сайта сегодня» не входят и скрываются галочкой.
- Секреты прячет `LogMask` (ключи входа, токены, пароли, идентификаторы сессий — остаются первые четыре
  символа). Дамп окружения запроса (`logVars`) наружу не уходит: из него берётся только адрес и метод
  запроса для записей того же запроса.
- Эндпоинт `GET /admin/log/system-log/` (`view=groups|list`, `level`, `search`, `hide_noise`, `offset`).
  Новое поле записи лога на экране — в `LogController::present()`: наружу уходят только перечисленные там ключи.

---

## 10. Подводные камни

1. **Таблица `user` и RBAC-таблицы `auth_*` создаются миграцией модуля.** Если в проекте
   уже есть такие таблицы — миграция упадёт; разводите через `tablePrefix` или адаптируйте.
2. **PK только `id`.** Составные/иные ключи не поддерживаются универсальным CRUD.
3. **Атрибут не в `rules()` — не сохраняется.** Самая частая причина «поле не сохраняется».
4. **Виртуальное свойство ≠ имя связи** (`$tag_ids` + `getTags()`).
5. **Пустые `list`/`data` → пустая таблица/форма.** Заполняйте оба.
6. **`findOne(['table_name' => ...])` перед созданием `AdminModel`:** записи для новых таблиц
   могли быть созданы автоматически при открытии `/admin/components/`.
7. **`authManager` и `settings` нужны в консольном конфиге**, иначе миграции с `AdminModel`
   не создадут разрешения.
8. **Имя разрешения содержит `\`:** в PHP пишите `Product::class . '\\view'`.
9. **Alias уникален, транслитерируется и не может быть зарезервированным** (§11).
10. **URL файлов начинаются с `/web/`** — убедитесь, что они отдаются веб-сервером.
11. **`set()` настроек не задаёт label/description** — для видимых настроек используйте AR `Settings`.
12. **`MailService::send()` не бросает исключений** — проверяйте возвращаемое значение.
13. **Доступ к редактору компонентов — только `superAdminRole`**, к настройкам и письмам —
    `superAdminRole`/`admin`, к ролям — разрешение `manageRoles`.
14. **Вложенный пункт меню для компонента** — `in_menu = 0`, пункт добавлять вручную.
15. **Дата в строковой колонке** сохраняется как `Y-m-dTH:i:s`; для MySQL это допустимо,
    для других СУБД используйте int-timestamp.
16. **Ассеты админки после обновления.** Бандлы общей папки `assets/` наследуют
    `Mitisk\Yii2Admin\assets\PackageAsset`: у всех одни исключения публикации (SVG/JS/спрайты Font Awesome,
    лишние сборки Ace, `src/`, PHP-классы), иначе папку наполнит тот бандл, что опубликует её первым.
    В режиме копирования в web/assets уходит ~1 400 файлов (~35 МБ) вместо 29 тысяч (131 МБ). Первый
    обычный запрос админки публикует папку сам, без лимита времени, и кладёт отметку `.published`
    (`components/AssetPublisher`); папку без отметки старше 10 минут считает оборванной копией и
    копирует заново. Новый бандл с `sourcePath = '@Mitisk/Yii2Admin/assets'` — наследник `PackageAsset`
    (страж `tests/unit/assets/PackageAssetPublishTest.php`), нужный ему файл не должен попадать под исключения.

## 10a. Тесты пакета

PHPUnit, папка `tests/` (в дистрибутив Packagist не попадает — `.gitattributes`). Нужна пустая
MySQL-база: `tests/bootstrap.php` сам применяет миграции модуля и тестовые таблицы
(`tests/_app/migrations`) и пишет `GENERAL.version`. Доступы — в `phpunit.xml` (копия
`phpunit.xml.dist`, в git не попадает) или в `YII2ADMIN_TEST_DSN` / `_USER` / `_PASSWORD`.

```bash
vendor/bin/phpunit            # пакет установлен отдельно (composer install в его папке)
../../vendor/bin/phpunit      # пакет подключён в приложение как packages/yii2-admin
```

- `tests/TestCase.php` поднимает веб-приложение с модулем admin и открывает транзакцию, которая
  откатывается после теста. Экшены — `$this->runAction('admin/core/update', $query, $post)`,
  вход — `loginAs($id)` (1 — администратор из сида), пользователь с правами — `createUser()`,
  тестовый раздел «Заметки» (`tests/_app/models/Note`) — `registerNoteComponent($adminActions, $data)`.
- Ассеты в тестах не копируются (`tests/_app/NullAssetManager`), сессия — в памяти (`ArraySession`).
- Новая колонка тестовой сущности — новая миграция в `tests/_app/migrations` (старые уже применены
  к тестовым БД разработчиков).
- Исправление бага начинается с теста, который его воспроизводит.

**Тесты проекта, где стоит пакет:** вход в админку — `Mitisk\Yii2Admin\testing\AdminSession::login()`
(роль `admin`; `login(['manager'], ['role' => 9])` — свои роли и обязательные колонки таблицы `user`
проекта). Создаёт пользователя или берёт существующего по `username`, недостающие роли, записывает
`GENERAL.version` (без неё `/admin/*` уводит на страницу обновления) и логинит `adminUser`. В Codeception
functional для `/admin/*` нужен ещё `request.isConsoleRequest = false` в тестовом конфиге — иначе модуль
в CLI не подставляет `adminUser` вместо `user`. Письма в тестах — `Yii::$container->set(MailService::class,
['mailer' => 'mailer'])` (§6).

---

## 11. Справочник

### Таблицы модуля
`user`, `admin_model`, `admin_model_info`, `admin_controller_map`, `admin_widget`,
`admin_widget_component`, `admin_note`, `admin_user_map`, `admin_audit_log`,
`email_templates`, `file`, `menu`, `settings`, `settings_block`, `seo_rules`, `admin_cron_task`, `admin_cron_log`,
`content_block` (§9b), `page`, `page_redirect` (§9c),
`auth_item`, `auth_item_child`, `auth_assignment`, `auth_rule`, `migration`.

### Роли и иерархия (seed)
- `superAdminRole` → `admin`, `superAdmin`
- `admin` → `manager`, `deleteUsers`, `manageRoles`, `manageSystem`, `manageUserRoles`,
  `viewContent`, `editContent`, `manageContent`
- `manager` → `moderator`, `createUsers`, `updateUsers`, + `{FQCN}\*` компонентов с `in_menu = 1`
- `moderator` → `user`, `updateUsers`, `viewReports`, `viewUsers`
- `user` → `accessAdmin`; `guest`
- `contentManager` («Контент-менеджер») → `accessAdmin`, `viewContent`, `editContent`, `manageContent`

Разрешения: `accessAdmin`, `viewUsers`, `createUsers`, `updateUsers`, `deleteUsers`,
`manageUserRoles`, `manageRoles`, `manageSystem`, `superAdmin`, `viewReports`,
`viewContent`, `editContent`, `manageContent`, `{FQCN}\view|create|update|delete`.

### Зарезервированные alias / controller_id
Технические: `index`, `error`, `captcha`, `contact`, `login`, `logout`, `default`, `auth`,
`user`, `settings`, `role`, `menu`, `components`, `ajax`, `ajax-widget`, `ajax-note`.
Встроенные контроллеры модуля (с версии 1.7.0 тоже в списке технических): `bar`, `core`, `email-template`,
`seo-rule`, `log`, `model-info`, `content`, `content-block`, `page`, `pages`, `sitemap`, `waf`, `cron`.
Плюс все существующие alias компонентов и controller_id.

Корневые адреса страниц (§9c) резервируются отдельно, в `PagePath::RESERVED` и `PageService::reservedSegments()`.

### Основные классы
| Класс | Назначение |
|---|---|
| `Mitisk\Yii2Admin\Module` | модуль, URL-правила, карта контроллеров, проверка версии |
| `Mitisk\Yii2Admin\models\AdminModel` | запись компонента (`admin_model`) |
| `Mitisk\Yii2Admin\core\models\AdminModel` | обёртка над AR-моделью проекта: права, колонки, поля, поиск |
| `Mitisk\Yii2Admin\core\controllers\AdminController` | универсальный CRUD |
| `Mitisk\Yii2Admin\fields\Field` и наследники | типы полей формы/таблицы |
| `Mitisk\Yii2Admin\fields\FieldsHelper` | `getFiles()`, `getValues()`, `detectLabelAttribute()` |
| `Mitisk\Yii2Admin\models\File` | файлы, `getUrl()`, `isImage()` |
| `Mitisk\Yii2Admin\components\FileStorage` | local / ftp / s3 |
| `Mitisk\Yii2Admin\components\SettingsComponent`, `models\Settings`, `models\SettingsBlock` | настройки |
| `Mitisk\Yii2Admin\components\MailService`, `models\EmailTemplate` | письма |
| `Mitisk\Yii2Admin\models\Menu`, `widgets\MenuWidget`, `components\MenuHelper` | меню |
| `Mitisk\Yii2Admin\models\AdminControllerMap`, `components\ExtAdminController` | свои контроллеры |
| `Mitisk\Yii2Admin\models\AdminWidget` | виджеты дашборда |
| `Mitisk\Yii2Admin\models\AdminModelInfo` | инструкция к компоненту |
| `Mitisk\Yii2Admin\components\AuditService`, `models\AuditLog`, `components\audit\AuditActions`, `components\audit\AuditPresenter` | аудит и его показ (§9g) |
| `Mitisk\Yii2Admin\components\log\SystemLog`, `LogParser`, `LogMask` | лог приложения во вкладке «Ошибки сайта» (§9g) |
| `Mitisk\Yii2Admin\components\SelfUpdateService`, `commands\UpdateController` | самообновление через composer |
| `Mitisk\Yii2Admin\components\SeoManager`, `models\SeoRule` | SEO |
| `Mitisk\Yii2Admin\widgets\AdminBar`, `components\AdminBarComponent`, `components\AdminBarState`, `controllers\BarController` | панель администратора на сайте (§9a) |
| `Mitisk\Yii2Admin\widgets\ContentBlock`, `components\ContentBlockService` (`Yii::$app->blocks`), `models\ContentBlock`, `enums\BlockType` | текстовые блоки раздела «Контент» (§9b) |
| `Mitisk\Yii2Admin\models\Page`, `components\PageService` (`Yii::$app->pages`), `components\PageUrlRule`, `enums\PageStatus`, `components\content\ShortcodeService` | страницы раздела «Контент», шорткоды (§9c) |
| `Mitisk\Yii2Admin\models\AdminUser` | пользователь админки, RBAC-трейт (`assignRole`, `revokeRole`, `can`) |
| `Mitisk\Yii2Admin\models\LoginForm`, `components\MfaHelper`, `components\MfaSetup` | вход по шагам, код из приложения, подключение приложения (§9e) |

### Представления и массовая правка (1.10.0)

Сохранённые представления и персональные настройки таблиц обслуживают классы ListViews и ListColumns.
Таблицы admin_list_view и admin_list_state хранят представления и персональные настройки.
Поле admin_widget_component.preset_id связывает виджет на главной с сохранённым представлением.
POST list-settings сохраняет настройки, POST selection возвращает id по фильтру,
POST batch принимает selection (JSON-массив id), operation и value. Пользовательские действия
регистрируются в Module::$batchActions по классу модели. Пример и права описаны в README.
Интерфейс списка собирается из assets/src/admin/grid-selection.js и record-list.css.

### URL-схема компонента
`/admin/<alias>/` список · `/admin/<alias>/create/` · `/admin/<alias>/update/?id=N` ·
`/admin/<alias>/view/?id=N` · `POST /admin/<alias>/delete/?id=N` ·
`POST /admin/<alias>/batch-delete/` (`ids[]`) · `POST /admin/<alias>/update-attribute/`
(AJAX, `items[]{id,model,attribute,value}`) · `/admin/<alias>/instruction/`.
