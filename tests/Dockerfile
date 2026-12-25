# The image for the pretended server of tests/game.py: like the usual ones it runs the start command of the panel.
# docker build -t byteprint-terraria-test:1 tests
FROM byteprint-game:1
CMD ["bash", "-c", "eval \"exec $(echo \"$STARTUP\" | sed -e 's/{{/${/g' -e 's/}}/}/g')\""]
