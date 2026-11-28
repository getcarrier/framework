<p>
<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/getcarrier/carrier/main/brand/carrier-lockup-dark.svg">
  <img alt="Carrier" src="https://raw.githubusercontent.com/getcarrier/carrier/main/brand/carrier-lockup-light.svg" width="324" height="36">
</picture>
</p>

# carrier/framework

The framework behind Carrier: telnet, SSH, rlogin and websocket transports, the terminal layer, ANSI art, menus, access conditions, doors, accounts and the `php carrier` console, on [Tempest](https://tempestphp.com) and [Amp](https://amphp.org). It also ships the kits that `php carrier install` copies into a board.

Start a new board from the starter project rather than requiring this package directly:

```bash
composer create-project carrier/app my-board
```

Documentation is at [carrierbbs.com/docs](https://carrierbbs.com/docs). Issues and pull requests go to the monorepo, [getcarrier/carrier](https://github.com/getcarrier/carrier). This repository is a read-only split of its `packages/framework` folder.

MIT licensed. The VGA font in the web kit is by VileR (CC BY-SA 4.0); see `kits/web/resources/web/assets/vendor/`.
