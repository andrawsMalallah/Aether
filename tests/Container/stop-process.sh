#!/bin/sh
# Stops the processes whose command starts with the given text. The image has no pkill.
found=1
for process in /proc/[0-9]*; do
    case "$(cat "$process/cmdline" 2>/dev/null | tr '\0' ' ')" in
        "$1"*) kill -TERM "${process#/proc/}" && found=0 ;;
    esac
done
exit "$found"
