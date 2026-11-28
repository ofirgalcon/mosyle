#!/bin/bash

# mosyle controller
CTL="${BASEURL}index.php?/module/mosyle/"

# Get the scripts in the proper directories
"${CURL[@]}" "${CTL}get_script/mosyle.sh" -o "${MUNKIPATH}preflight.d/mosyle.sh"

# Check exit status of curl
if [ $? = 0 ]; then
	# Make executable
	chmod a+x "${MUNKIPATH}preflight.d/mosyle.sh"

	# Set preference to include this file in the preflight check
	setreportpref "mosyle" "${CACHEPATH}mosyle.plist"

else
	echo "Failed to download all required components!"
	rm -f "${MUNKIPATH}preflight.d/mosyle.sh"

	# Signal that we had an error
	ERR=1
fi
