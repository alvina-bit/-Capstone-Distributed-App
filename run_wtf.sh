#!/bin/bash
JAR_FILE="WTF.java"
JAVA_OPTS="-Xmx512m"
java $JAVA_OPTS "$JAR_FILE" "$@"