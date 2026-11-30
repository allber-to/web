#!/bin/sh
set -eu
# O init oficial reconhece estes argumentos e executa migração/seeder antes do wrapper.
export PATH="/usr/local/lib/allberto:$PATH"
exec /usr/local/bin/init.sh "$@"
