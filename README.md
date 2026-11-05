<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400"></a></p>

<p align="center">
<a href="https://travis-ci.org/laravel/framework"><img src="https://travis-ci.org/laravel/framework.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains over 1500 video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the Laravel [Patreon page](https://patreon.com/taylorotwell).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Cubet Techno Labs](https://cubettech.com)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[Many](https://www.many.co.uk)**
- **[Webdock, Fast VPS Hosting](https://www.webdock.io/en)**
- **[DevSquad](https://devsquad.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[OP.GG](https://op.gg)**
- **[CMS Max](https://www.cmsmax.com/)**
- **[WebReinvent](https://webreinvent.com/?utm_source=laravel&utm_medium=github&utm_campaign=patreon-sponsors)**
- **[Lendio](https://lendio.com)**
- **[Romega Software](https://romegasoftware.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Google Play и RuStore

Настройки находятся в `.env`; имена всех параметров перечислены в `.env.example`.

Google Play: `GOOGLE_PLAY_BILLING_ENABLED=false` оставляет оплату отключённой. Для будущего подключения используются `GOOGLE_PLAY_PACKAGE_NAME`, `GOOGLE_PLAY_SERVICE_ACCOUNT_EMAIL`, `GOOGLE_PLAY_PRIVATE_KEY` и три `GOOGLE_PLAY_*_PRODUCT_ID`. Сервисному аккаунту нужны права Google Play Developer API на выбранное приложение. Приватный ключ хранится только на сервере, не в приложении и не в `EXPO_PUBLIC_*`/`VITE_*`. Для тестовых покупок лицензированного аккаунта есть отдельный флаг `GOOGLE_PLAY_ALLOW_TEST_PURCHASES`; в production он выключен.

Проверка выполняется через [Google Play purchases.productsv2](https://developers.google.com/android-publisher/api-ref/rest/v3/purchases.productsv2/getproductpurchasev2). Назначение покупки создаётся до оплаты и привязывает её к зарегистрированному пользователю, товару и квесту. Повторный чек не выдаёт доступ или расходники второй раз. В БД сохраняется SHA-256 токена, а не сам токен. Проверка отменённых, ожидающих оплаты, чужих и тестовых (если не разрешены) чеков завершается отказом.

При выкладке выполнить `composer install`, `php artisan migrate`, `php artisan config:clear`. Новые таблицы: `google_play_purchase_intents`, `google_play_purchases`, `ru_store_purchases`. Миграции ещё не запускались на рабочей БД. Нативное приложение Google завершает consumable-транзакцию после успешной серверной выдачи и повторяет проверку незавершённых покупок после перезапуска. RuStore сохраняет прежний API покупки без обязательного вызова `/payments/status`.

RuStore: `RUSTORE_KEY_ID`, `RUSTORE_PRIVATE_KEY`, `RUSTORE_APP_ID`, `RUSTORE_ENVIRONMENT` и три `RUSTORE_*_PRODUCT_ID`. Sandbox включается явно и не используется как автоматический резерв для production.

OAuth: `GOOGLE_WEB_CLIENT_ID`, `GOOGLE_ANDROID_CLIENT_ID`, `VK_CLIENT_ID`, `VK_WEB_CLIENT_ID`, `YANDEX_CLIENT_ID`, `YANDEX_WEB_CLIENT_ID`; прежний `AZP_KEY` читается как резерв для Android Google. Публичные ID допустимы в клиентском приложении; секреты service account — только на сервере.

До включения реальных Google-платежей нужны подходящий мерчант-аккаунт, тестирование подписанного APK на устройстве и проверка актуальных зависимостей (`composer audit`). Последующие возвраты денег и отзыв доступа требуют отдельной настройки бизнес-правил и уведомлений Google. Текущие тесты используют изолированную SQLite БД и тестовые ответы сервисов; реальные платежи не выполнялись.
