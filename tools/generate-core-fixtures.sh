#!/usr/bin/env bash
# Regenerates tests/fixtures/core/addresses.json from Bitcoin Core (offline, throwaway datadir).
# Needs bitcoind, bitcoin-cli and jq on PATH. Expected addresses always come from Core, never from this code base.
# Usage: tools/generate-core-fixtures.sh
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
inputs="$root/tests/fixtures/core/inputs.json"
output="$root/tests/fixtures/core/addresses.json"
work="$(mktemp -d)"
trap 'bitcoin-cli -datadir="$work/main" stop >/dev/null 2>&1 || true; bitcoin-cli -datadir="$work/signet" -signet stop >/dev/null 2>&1 || true; rm -rf "$work"' EXIT

cli_for() { # network -> cli command prefix
    if [ "$1" = "signet" ]; then echo "bitcoin-cli -rpcwait -datadir=$work/signet -signet"; else echo "bitcoin-cli -rpcwait -datadir=$work/main"; fi
}

mkdir -p "$work/main" "$work/signet"
bitcoind -datadir="$work/main" -connect=0 -listen=0 -dnsseed=0 -daemon >/dev/null
bitcoind -datadir="$work/signet" -signet -connect=0 -listen=0 -dnsseed=0 -daemon >/dev/null
sleep 5

derive() { # cli descriptor range -> first branch, JSON object index => address
    local cli="$1" desc="$2" lo="$3" hi="$4"
    $cli deriveaddresses "$desc" "[$lo,$hi]" | jq -c 'if (.[0] | type) == "array" then .[0] else . end'
}

result='[]'
count="$(jq length "$inputs")"
for ((n = 0; n < count; n++)); do
    descriptor="$(jq -r ".[$n].descriptor" "$inputs")"
    network="$(jq -r ".[$n].network" "$inputs")"
    cli="$(cli_for "$network")"
    info="$($cli getdescriptorinfo "$descriptor")"
    checksum="$(jq -r .checksum <<<"$info")"
    full="$descriptor#$checksum"
    low="$(derive "$cli" "$full" 0 9)"
    high="$(derive "$cli" "$full" 999 1000)"
    addresses="$(jq -n --argjson low "$low" --argjson high "$high" '
        ([range(0; 10)] | map(tostring)) as $lk | ($lk | to_entries | map({(.value): $low[.key]}) | add)
        + {"999": $high[0], "1000": $high[1]}')"
    result="$(jq --arg d "$descriptor" --arg c "$checksum" --arg net "$network" --argjson a "$addresses" \
        '. + [{descriptor: $d, checksum: $c, network: $net, addresses: $a}]' <<<"$result")"
done

jq -n --argjson cases "$result" '{generator: "bitcoin-core", note: "Produced by tools/generate-core-fixtures.sh from Bitcoin Core.", cases: $cases}' >"$output"
echo "wrote $output"
