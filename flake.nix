{
  description = "Arffornia website: `nix develop -c make check` with the PHP and Node versions of CI";

  inputs.nixpkgs.url = "https://channels.nixos.org/nixos-26.05/nixexprs.tar.xz";

  outputs =
    { nixpkgs, ... }:
    let
      systems = [
        "x86_64-linux"
        "aarch64-linux"
        "aarch64-darwin"
      ];
      forAll = f: nixpkgs.lib.genAttrs systems (system: f nixpkgs.legacyPackages.${system});
    in
    {
      devShells = forAll (
        pkgs:
        let
          php = pkgs.php85.buildEnv {
            extensions = { enabled, all }: enabled ++ (with all; [ pdo_pgsql pdo_sqlite zip mbstring intl gd pcntl ]);
            extraConfig = "memory_limit = 1G";
          };
        in
        {
          default = pkgs.mkShell {
            packages = [
              php
              php.packages.composer
              pkgs.nodejs_22
              pkgs.gnumake
            ];
          };
        }
      );
    };
}
